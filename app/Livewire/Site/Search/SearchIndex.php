<?php

namespace App\Livewire\Site\Search;

use App\Models\Article;
use App\Models\Document;
use App\Models\Event;
use App\Models\ForumTopic;
use App\Models\Training;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Busca do site (formulário do cabeçalho): procura o termo, como texto puro,
 * só nos conteúdos que as páginas do site já mostram ao usuário comum — Mural,
 * Notícias e SOS DPEMT (artigos publicados da categoria de cada página),
 * Documentos, Eventos e Capacitações publicados e tópicos do Fórum. Lista até
 * 5 resultados por grupo, cada um com link para o item (ou para a página do
 * módulo) e um "Ver tudo" do módulo. Um termo com menos de 2 caracteres só
 * mostra uma dica e não consulta o banco.
 */
class SearchIndex extends Component
{
    private const MIN_LENGTH = 2;

    private const MAX_LENGTH = 100;

    private const PER_GROUP = 5;

    private const SNIPPET_LENGTH = 160;

    #[Url]
    public string $q = '';

    /**
     * O termo chega pela URL (`?q=`), onde cabe qualquer sequência de bytes: os
     * que não são UTF-8 válido viram "?" aqui, senão o JSON do estado do
     * componente falha ("Malformed UTF-8") e a página dá erro 500.
     */
    public function mount(): void
    {
        $this->q = mb_scrub($this->q);
    }

    /**
     * O termo como a busca o enxerga: sem espaços nas pontas nem repetidos no
     * meio e cortado em MAX_LENGTH caracteres (o campo do navegador também
     * limita, mas a propriedade pública pode chegar com qualquer tamanho).
     */
    private function term(): string
    {
        return trim(mb_substr(Str::squish($this->q), 0, self::MAX_LENGTH));
    }

    /**
     * Restringe a consulta aos registros em que alguma das colunas casa com o
     * padrão LIKE. Os LIKEs ficam num grupo só (o OR não pode escapar do filtro
     * de publicação) e `!` é o caractere de escape do padrão, igual a
     * CouncilProcess::scopeSearch().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $query, array $columns, string $like): Builder
    {
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(function (Builder $group) use ($columns, $grammar, $like): void {
            foreach ($columns as $column) {
                $group->orWhereRaw($grammar->wrap($column)." like ? escape '!'", [$like]);
            }
        });
    }

    /**
     * Texto curto para o resultado: numa linha só e com no máximo SNIPPET_LENGTH caracteres.
     */
    private function snippet(?string $text): ?string
    {
        return filled($text) ? Str::limit(Str::squish($text), self::SNIPPET_LENGTH) : null;
    }

    /**
     * Junta os dados do resultado numa linha só, sem os vazios.
     *
     * @param  list<?string>  $parts
     */
    private function meta(array $parts): string
    {
        return collect($parts)->filter()->implode(' · ');
    }

    /**
     * Artigos publicados da categoria de sistema informada, com os mesmos
     * filtros de MuralIndex, NoticiasIndex e SosIndex. O corpo (HTML, às vezes
     * enorme) não é lido: a busca olha só o título e o resumo.
     *
     * @return Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>
     */
    private function articles(string $categorySlug, string $like): Collection
    {
        return $this->matching(
            Article::published()->whereHas('categories', fn (Builder $categories) => $categories->where('slug', $categorySlug)),
            ['title', 'excerpt'],
            $like,
        )
            ->select(['id', 'title', 'excerpt', 'published_at'])
            ->orderByDesc('published_at')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Article $article): array => [
                'id' => $article->id,
                'title' => $article->title,
                'snippet' => $this->snippet($article->excerpt),
                'meta' => $article->published_at->locale('pt_BR')->isoFormat('D [de] MMMM [de] YYYY'),
                'url' => route('mural.show', $article),
            ]);
    }

    /**
     * @return Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>
     */
    private function documents(string $like): Collection
    {
        return $this->matching(Document::with('category')->where('is_published', true), ['title', 'description'], $like)
            ->latest()
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Document $document): array => [
                'id' => $document->id,
                'title' => $document->title,
                'snippet' => $this->snippet($document->description),
                'meta' => $this->meta([$document->category?->name, $document->created_at->locale('pt_BR')->isoFormat('DD/MM/YYYY')]),
                'url' => route('documents.index'),
            ]);
    }

    /**
     * Eventos publicados, do que começa mais tarde para o mais antigo (a página
     * de Eventos mostra os de qualquer mês, passados ou futuros).
     *
     * @return Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>
     */
    private function events(string $like): Collection
    {
        return $this->matching(Event::where('is_published', true), ['title', 'description'], $like)
            ->orderByDesc('starts_at')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Event $event): array => [
                'id' => $event->id,
                'title' => $event->title,
                'snippet' => $this->snippet($event->description),
                'meta' => $this->meta([$event->starts_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm'), $event->location]),
                'url' => route('events.index'),
            ]);
    }

    /**
     * @return Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>
     */
    private function trainings(string $like): Collection
    {
        return $this->matching(Training::with('category')->where('is_published', true), ['title', 'description'], $like)
            ->latest()
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Training $training): array => [
                'id' => $training->id,
                'title' => $training->title,
                'snippet' => $this->snippet($training->description),
                'meta' => $this->meta([
                    $training->category?->name,
                    $training->workload_hours ? $training->workload_hours.'h' : null,
                    $training->starts_at?->locale('pt_BR')->isoFormat('DD/MM/YYYY'),
                ]),
                'url' => route('trainings.index'),
            ]);
    }

    /**
     * @return Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>
     */
    private function forumTopics(string $like): Collection
    {
        return $this->matching(ForumTopic::with('author')->withCount('replies'), ['title', 'body'], $like)
            ->latest()
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (ForumTopic $topic): array => [
                'id' => $topic->id,
                'title' => $topic->title,
                'snippet' => $this->snippet($topic->body),
                'meta' => $this->meta([
                    'por '.$topic->author->name,
                    $topic->created_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm'),
                    $topic->replies_count.' '.($topic->replies_count === 1 ? 'resposta' : 'respostas'),
                ]),
                'url' => route('forum.show', $topic),
            ]);
    }

    /**
     * Só os grupos com resultado, na ordem do menu do site. O termo vira um
     * padrão LIKE de texto puro: `%`, `_` e o próprio `!` (o caractere de
     * escape) não agem como curingas.
     *
     * @return Collection<int, array{key: string, label: string, icon: string, url: string, items: Collection<int, array{id: int, title: string, snippet: ?string, meta: string, url: string}>}>
     */
    private function groups(string $term): Collection
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return collect([
            ['key' => 'mural', 'label' => 'Mural', 'icon' => 'newspaper', 'url' => route('mural.index'), 'items' => $this->articles('mural', $like)],
            ['key' => 'noticias', 'label' => 'Notícias', 'icon' => 'comment-dots', 'url' => route('noticias.index'), 'items' => $this->articles('noticia', $like)],
            ['key' => 'sos', 'label' => 'SOS DPEMT', 'icon' => 'life-ring', 'url' => route('sos.index'), 'items' => $this->articles('sos-dpemt', $like)],
            ['key' => 'documentos', 'label' => 'Documentos', 'icon' => 'file-lines', 'url' => route('documents.index'), 'items' => $this->documents($like)],
            ['key' => 'eventos', 'label' => 'Eventos', 'icon' => 'calendar-days', 'url' => route('events.index'), 'items' => $this->events($like)],
            ['key' => 'capacitacoes', 'label' => 'Capacitações', 'icon' => 'graduation-cap', 'url' => route('trainings.index'), 'items' => $this->trainings($like)],
            ['key' => 'forum', 'label' => 'Fórum', 'icon' => 'comments', 'url' => route('forum.index'), 'items' => $this->forumTopics($like)],
        ])->filter(fn (array $group): bool => $group['items']->isNotEmpty())->values();
    }

    public function render(): View
    {
        $term = $this->term();
        $searchable = mb_strlen($term) >= self::MIN_LENGTH;

        return view('livewire.site.search.search-index', [
            'term' => $term,
            'searchable' => $searchable,
            'groups' => $searchable ? $this->groups($term) : collect(),
        ])->layout('layouts.app', ['title' => 'Busca']);
    }
}
