<?php

namespace App\Livewire\Admin\Articles;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\Article;
use App\Models\Category;
use App\Services\ActivityLogger;
use App\Services\LikeSearch;
use App\Services\StoredFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tela admin "Gerenciar Notícias": lista todos os artigos (Notícias, Mural
 * e SOS DPEMT são a mesma tabela, só filtrada por categoria — "Mural" é só
 * mais uma categoria entre as outras), em formato de cards com busca,
 * filtro por categoria/ano numa barra lateral, e permite publicar/
 * despublicar e excluir cada um. Criar e editar acontecem em páginas
 * próprias (admin.articles.create/edit).
 */
class ArticleIndex extends Component
{
    use ClampsPagination, WithPagination;

    public string $search = '';

    public string $categoryId = '';

    public string $year = '';

    /** @var array<int, int> */
    public array $selected = [];

    public function updated(string $property): void
    {
        // Volta para a primeira página sempre que um filtro muda, para não
        // deixar o admin "preso" numa página que não existe mais no resultado filtrado.
        if (in_array($property, ['search', 'categoryId', 'year'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'categoryId', 'year');
        $this->selected = [];
    }

    public function togglePublish(int $articleId): void
    {
        abort_unless(auth()->user()->can('articles.update'), 403);

        $article = Article::findOrFail($articleId);

        if ($article->is_published) {
            $article->update(['is_published' => false]);
            ActivityLogger::deactivated($article);
            $this->dispatch('toast', title: 'Artigo', message: 'Artigo despublicado.', variant: 'warning');
        } else {
            $article->update([
                'is_published' => true,
                'published_at' => $article->published_at ?? $article->created_at,
            ]);
            ActivityLogger::activated($article);
            $this->dispatch('toast', title: 'Artigo', message: 'Artigo publicado com sucesso.', variant: 'success');
        }
    }

    public function delete(int $articleId): void
    {
        abort_unless(auth()->user()->can('articles.delete'), 403);

        $this->destroyArticle(Article::findOrFail($articleId));
        $this->dispatch('toast', title: 'Artigo', message: 'Artigo excluído com sucesso.', variant: 'danger');
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->articles->pluck('id')->all();

        if (array_diff($pageIds, $this->selected) === []) {
            $this->selected = array_values(array_diff($this->selected, $pageIds));
        } else {
            $this->selected = array_values(array_unique(array_merge($this->selected, $pageIds)));
        }
    }

    public function deselectAll(): void
    {
        $this->selected = [];
    }

    public function bulkPublish(): void
    {
        abort_unless(auth()->user()->can('articles.update'), 403);

        $articles = Article::whereIn('id', $this->selected)->where('is_published', false)->get();

        foreach ($articles as $article) {
            $article->update(['is_published' => true, 'published_at' => $article->published_at ?? $article->created_at]);
            ActivityLogger::activated($article);
        }

        $this->selected = [];
        $message = $articles->isNotEmpty() ? $articles->count().' artigo(s) publicado(s) com sucesso.' : 'Nenhum rascunho selecionado para publicar.';
        $this->dispatch('toast', title: 'Artigos', message: $message, variant: $articles->isNotEmpty() ? 'success' : 'warning');
    }

    public function bulkUnpublish(): void
    {
        abort_unless(auth()->user()->can('articles.update'), 403);

        $articles = Article::whereIn('id', $this->selected)->where('is_published', true)->get();

        foreach ($articles as $article) {
            $article->update(['is_published' => false]);
            ActivityLogger::deactivated($article);
        }

        $this->selected = [];
        $message = $articles->isNotEmpty() ? $articles->count().' artigo(s) despublicado(s).' : 'Nenhum artigo publicado selecionado.';
        $this->dispatch('toast', title: 'Artigos', message: $message, variant: 'warning');
    }

    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('articles.delete'), 403);

        $articles = Article::whereIn('id', $this->selected)->get();

        foreach ($articles as $article) {
            $this->destroyArticle($article);
        }

        $this->selected = [];
        $this->dispatch('toast', title: 'Artigos', message: $articles->count().' artigo(s) excluído(s) com sucesso.', variant: 'danger');
    }

    /**
     * Exclui o artigo e o que dependia dele. Os comentários (com as respostas)
     * e os vínculos com categorias saem pelo cascade do banco; as curtidas
     * (tabela polimórfica, sem chave estrangeira) saem aqui. Os arquivos
     * (imagem em destaque, anexos e imagens do corpo) só saem do disco depois
     * de o artigo sumir e se nenhum outro registro os usar.
     */
    private function destroyArticle(Article $article): void
    {
        $featuredImage = $article->featured_image;
        $body = $article->body;
        $attachments = collect($article->custom_fields ?? [])
            ->whereIn('type', ['arquivo', 'imagem'])
            ->pluck('value')
            ->all();

        DB::transaction(function () use ($article): void {
            $article->likedByUsers()->detach();
            $article->delete();
        });

        ActivityLogger::deleted($article);

        StoredFiles::deleteIfUnreferenced($featuredImage);
        foreach ($attachments as $attachment) {
            StoredFiles::deleteIfUnreferenced($attachment);
        }
        StoredFiles::replaceInHtml($body, null);
    }

    /**
     * @return Builder<Article>
     */
    private function filteredQuery(): Builder
    {
        $query = Article::with(['categories', 'author'])->withCount('likedByUsers');

        if ($this->search !== '') {
            LikeSearch::apply($query, ['title', 'excerpt'], $this->search);
        }

        if ($this->categoryId !== '') {
            $query->whereHas('categories', fn ($q) => $q->where('categories.id', $this->categoryId));
        }

        if ($this->year !== '') {
            $query->whereYear('published_at', $this->year);
        }

        return $query;
    }

    /**
     * Isolada num island (ver article-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function articles(): LengthAwarePaginator
    {
        return $this->paginateClamped($this->filteredQuery()->latest('published_at')->latest('id'), 6);
    }

    #[Computed]
    public function allSelectedOnPage(): bool
    {
        return $this->articles->isNotEmpty() && array_diff($this->articles->pluck('id')->all(), $this->selected) === [];
    }

    public function render()
    {
        // Ano => quantidade, agrupado no banco (o projeto roda em SQLite): evita
        // carregar o published_at de todos os artigos a cada tecla digitada.
        $archiveYears = Article::whereNotNull('published_at')
            ->selectRaw("cast(strftime('%Y', published_at) as integer) as archive_year, count(*) as total")
            ->groupBy('archive_year')
            ->orderByDesc('archive_year')
            ->pluck('total', 'archive_year');

        return view('livewire.admin.articles.article-index', [
            'totalArticles' => Article::count(),
            'publishedArticles' => Article::published()->count(),
            'draftArticles' => Article::where('is_published', false)->count(),
            'totalLikes' => DB::table('likes')->where('likeable_type', 'article')->count(),
            'categories' => Category::withCount('articles')->orderBy('name')->get(),
            'archiveYears' => $archiveYears,
            'popularPosts' => Article::published()->withCount('likedByUsers')->orderByDesc('liked_by_users_count')->take(3)->get(),
        ])->layout('layouts.admin', ['title' => 'Gerenciar Notícias']);
    }
}
