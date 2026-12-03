<?php

namespace App\Livewire\Site\Mural;

use App\Livewire\Concerns\ClampsPagination;
use App\Livewire\Concerns\TogglesLikes;
use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Lista pública de todas as matérias (de qualquer categoria — Mural,
 * Notícias ou SOS) marcadas com uma determinada tag, acessada ao clicar
 * num selo #tag na página de leitura de uma matéria.
 */
class ArticlesByTag extends Component
{
    use ClampsPagination, TogglesLikes, WithPagination;

    public string $tag;

    public function mount(string $tag): void
    {
        $this->tag = $tag;
    }

    private function taggedQuery(): Builder
    {
        // A tag é só o nome da categoria: filtra pela relação em vez do
        // campo `tags` (uma cópia preenchida só ao salvar a matéria, que
        // fica desatualizada para matérias antigas, nunca resalvas).
        return Article::published()->whereHas('categories', fn ($query) => $query->where('name', $this->tag));
    }

    public function toggleLike(int $articleId): void
    {
        $article = $this->taggedQuery()->findOrFail($articleId);

        $this->toggleLikeFor($article, auth()->user());
    }

    /**
     * Isolada num island (ver articles-by-tag.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function articles(): LengthAwarePaginator
    {
        return $this->paginateClamped(
            $this->taggedQuery()
                ->withLikeState(auth()->id())
                ->with('categories')
                ->orderByDesc('published_at'),
            8,
        );
    }

    public function render(): View
    {
        return view('livewire.site.mural.articles-by-tag', [
            'popularTags' => Article::popularTags(),
        ])->layout('layouts.app', ['title' => 'Tag: #'.$this->tag]);
    }
}
