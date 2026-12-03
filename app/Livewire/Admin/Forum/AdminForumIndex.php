<?php

namespace App\Livewire\Admin\Forum;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Services\ActivityLogger;
use App\Services\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tela admin "Fórum": lista os tópicos criados pelos usuários no fórum
 * interno, permitindo moderar excluindo tópicos indevidos. As respostas do
 * tópico excluído saem junto pela chave estrangeira com `on delete cascade`
 * de `forum_replies.forum_topic_id`.
 */
class AdminForumIndex extends Component
{
    use ClampsPagination, WithPagination;

    public string $search = '';

    /** @var array<int, int> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    /**
     * @return Builder<ForumTopic>
     */
    private function filteredQuery(): Builder
    {
        return ForumTopic::when($this->search !== '', fn ($query) => $query->where(fn ($query) => LikeSearch::apply($query, ['title'], $this->search)
            ->orWhereHas('author', fn ($query) => LikeSearch::apply($query, ['name'], $this->search))));
    }

    public function delete(int $topicId): void
    {
        abort_unless(auth()->user()->can('forum.delete'), 403);

        $topic = ForumTopic::findOrFail($topicId);
        $topic->delete();
        ActivityLogger::deleted($topic);
        $this->selected = array_values(array_diff($this->selected, [$topicId]));
        $this->dispatch('toast', title: 'Fórum', message: 'Tópico excluído com sucesso.', variant: 'danger');
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->topics->pluck('id')->all();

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

    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('forum.delete'), 403);

        $topics = ForumTopic::whereIn('id', $this->selected)->get();

        foreach ($topics as $topic) {
            $topic->delete();
            ActivityLogger::deleted($topic);
        }

        $this->selected = [];
        $message = $topics->isNotEmpty() ? $topics->count().' tópico(s) excluído(s) com sucesso.' : 'Nenhum tópico selecionado para excluir.';
        $this->dispatch('toast', title: 'Fórum', message: $message, variant: $topics->isNotEmpty() ? 'danger' : 'warning');
    }

    /**
     * Isolada num island (ver admin-forum-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function topics(): LengthAwarePaginator
    {
        return $this->paginateClamped($this->filteredQuery()->with('author')->withCount('replies')->latest());
    }

    #[Computed]
    public function allSelectedOnPage(): bool
    {
        return $this->topics->isNotEmpty() && array_diff($this->topics->pluck('id')->all(), $this->selected) === [];
    }

    public function render()
    {
        return view('livewire.admin.forum.admin-forum-index', [
            'totalTopics' => ForumTopic::count(),
            'totalReplies' => ForumReply::count(),
        ])->layout('layouts.admin', ['title' => 'Fórum']);
    }
}
