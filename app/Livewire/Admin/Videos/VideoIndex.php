<?php

namespace App\Livewire\Admin\Videos;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\Video;
use App\Services\ActivityLogger;
use App\Services\LikeSearch;
use App\Services\StoredFiles;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tela admin "Vídeos": lista os vídeos cadastrados, permitindo editar,
 * publicar/despublicar e excluir cada um.
 */
class VideoIndex extends Component
{
    use ClampsPagination, WithPagination;

    public ?int $editingVideoId = null;

    public string $search = '';

    public string $status = 'all';

    /** @var array<int, int> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    #[On('video-saved')]
    public function refreshList(): void
    {
        $this->editingVideoId = null;
        $this->dispatch('close-modal', 'video-form');
    }

    public function edit(int $videoId): void
    {
        $this->editingVideoId = $videoId;
    }

    public function closeForm(): void
    {
        $this->editingVideoId = null;
    }

    public function togglePublish(int $videoId): void
    {
        abort_unless(auth()->user()->can('videos.update'), 403);

        $video = Video::findOrFail($videoId);
        $willBePublished = ! $video->is_published;
        $video->update(['is_published' => $willBePublished]);
        $willBePublished ? ActivityLogger::activated($video) : ActivityLogger::deactivated($video);
        $this->dispatch('toast', title: 'Vídeo', message: $willBePublished ? 'Vídeo publicado com sucesso.' : 'Vídeo despublicado.', variant: $willBePublished ? 'success' : 'warning');
    }

    public function delete(int $videoId): void
    {
        abort_unless(auth()->user()->can('videos.delete'), 403);

        $this->deleteVideo(Video::findOrFail($videoId));
        $this->selected = array_values(array_diff($this->selected, [$videoId]));
        $this->dispatch('toast', title: 'Vídeo', message: 'Vídeo excluído com sucesso.', variant: 'danger');
    }

    /**
     * Exclui o vídeo e o que depende dele: as curtidas (tabela polimórfica,
     * sem chave estrangeira no item, que continuariam inflando as contagens)
     * e a miniatura enviada, se houver — o arquivo só sai do disco depois da
     * exclusão e se nenhum outro registro o referenciar.
     */
    private function deleteVideo(Video $video): void
    {
        DB::transaction(function () use ($video): void {
            $video->likedByUsers()->detach();
            $video->delete();
        });

        ActivityLogger::deleted($video);
        StoredFiles::deleteIfUnreferenced($video->thumbnail_path);
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->videos->pluck('id')->all();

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
        abort_unless(auth()->user()->can('videos.update'), 403);

        $videos = Video::whereIn('id', $this->selected)->where('is_published', false)->get();

        foreach ($videos as $video) {
            $video->update(['is_published' => true]);
            ActivityLogger::activated($video);
        }

        $this->selected = [];
        $message = $videos->isNotEmpty() ? $videos->count().' vídeo(s) publicado(s) com sucesso.' : 'Nenhum rascunho selecionado para publicar.';
        $this->dispatch('toast', title: 'Vídeos', message: $message, variant: $videos->isNotEmpty() ? 'success' : 'warning');
    }

    public function bulkUnpublish(): void
    {
        abort_unless(auth()->user()->can('videos.update'), 403);

        $videos = Video::whereIn('id', $this->selected)->where('is_published', true)->get();

        foreach ($videos as $video) {
            $video->update(['is_published' => false]);
            ActivityLogger::deactivated($video);
        }

        $this->selected = [];
        $message = $videos->isNotEmpty() ? $videos->count().' vídeo(s) despublicado(s).' : 'Nenhum vídeo publicado selecionado.';
        $this->dispatch('toast', title: 'Vídeos', message: $message, variant: 'warning');
    }

    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('videos.delete'), 403);

        $videos = Video::whereIn('id', $this->selected)->get();

        foreach ($videos as $video) {
            $this->deleteVideo($video);
        }

        $this->selected = [];
        $this->dispatch('toast', title: 'Vídeos', message: $videos->count().' vídeo(s) excluído(s) com sucesso.', variant: 'danger');
    }

    /**
     * Isolada num island (ver video-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function videos()
    {
        return $this->paginateClamped(
            Video::when($this->search !== '', fn ($query) => LikeSearch::apply($query, ['title'], $this->search))
                ->when($this->status === 'published', fn ($query) => $query->where('is_published', true))
                ->when($this->status === 'draft', fn ($query) => $query->where('is_published', false))
                ->latest()
        );
    }

    #[Computed]
    public function allSelectedOnPage(): bool
    {
        return $this->videos->isNotEmpty() && array_diff($this->videos->pluck('id')->all(), $this->selected) === [];
    }

    public function render()
    {
        return view('livewire.admin.videos.video-index', [
            'editingVideo' => $this->editingVideoId ? Video::find($this->editingVideoId) : null,
            'totalVideos' => Video::count(),
            'publishedVideos' => Video::where('is_published', true)->count(),
        ])->layout('layouts.admin', ['title' => 'Vídeos']);
    }
}
