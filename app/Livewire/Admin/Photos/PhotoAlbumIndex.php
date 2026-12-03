<?php

namespace App\Livewire\Admin\Photos;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Services\ActivityLogger;
use App\Services\LikeSearch;
use App\Services\StoredFiles;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tela admin "Fotos": lista os álbuns de fotos cadastrados, permitindo
 * editar, publicar/despublicar e excluir cada um.
 */
class PhotoAlbumIndex extends Component
{
    use ClampsPagination, WithPagination;

    public ?int $editingAlbumId = null;

    public ?int $viewingAlbumId = null;

    public string $search = '';

    /** @var array<int, int> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    #[On('photo-album-saved')]
    public function refreshList(): void
    {
        $this->editingAlbumId = null;
        $this->dispatch('close-modal', 'photo-album-form');
    }

    public function edit(int $albumId): void
    {
        $this->editingAlbumId = $albumId;
    }

    public function closeForm(): void
    {
        $this->editingAlbumId = null;
    }

    public function view(int $albumId): void
    {
        $this->viewingAlbumId = $albumId;
    }

    public function togglePublish(int $albumId): void
    {
        abort_unless(auth()->user()->can('photos.update'), 403);

        $album = PhotoAlbum::findOrFail($albumId);
        $willBePublished = ! $album->is_published;
        $album->update(['is_published' => $willBePublished]);
        $willBePublished ? ActivityLogger::activated($album) : ActivityLogger::deactivated($album);
        $this->dispatch('toast', title: 'Álbum de Fotos', message: $willBePublished ? 'Álbum publicado com sucesso.' : 'Álbum despublicado.', variant: $willBePublished ? 'success' : 'warning');
    }

    public function delete(int $albumId): void
    {
        abort_unless(auth()->user()->can('photos.delete'), 403);

        $this->deleteAlbum(PhotoAlbum::findOrFail($albumId));
        $this->selected = array_values(array_diff($this->selected, [$albumId]));
        $this->dispatch('toast', title: 'Álbum de Fotos', message: 'Álbum excluído com sucesso.', variant: 'danger');
    }

    /**
     * Exclui o álbum e o que depende dele: as curtidas (tabela polimórfica,
     * sem chave estrangeira no item, que continuariam inflando as contagens) e
     * os arquivos, a capa e a imagem de cada foto. As fotos saem do banco junto
     * com o álbum (cascata), então os caminhos são lidos ANTES de excluir; os
     * arquivos só saem do disco depois, e apenas os que nenhum outro registro
     * (outro álbum, artigo, Biblioteca de Mídia...) ainda referencia.
     */
    private function deleteAlbum(PhotoAlbum $album): void
    {
        $paths = $album->photos()->pluck('image_path')->push($album->cover_image_path)->filter()->unique();

        DB::transaction(function () use ($album): void {
            $album->likedByUsers()->detach();
            $album->delete();
        });

        ActivityLogger::deleted($album);

        foreach ($paths as $path) {
            StoredFiles::deleteIfUnreferenced($path);
        }
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->albums->pluck('id')->all();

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
        abort_unless(auth()->user()->can('photos.update'), 403);

        $albums = PhotoAlbum::whereIn('id', $this->selected)->where('is_published', false)->get();

        foreach ($albums as $album) {
            $album->update(['is_published' => true]);
            ActivityLogger::activated($album);
        }

        $this->selected = [];
        $message = $albums->isNotEmpty() ? $albums->count().' álbum(ns) publicado(s) com sucesso.' : 'Nenhum rascunho selecionado para publicar.';
        $this->dispatch('toast', title: 'Álbuns de Fotos', message: $message, variant: $albums->isNotEmpty() ? 'success' : 'warning');
    }

    public function bulkUnpublish(): void
    {
        abort_unless(auth()->user()->can('photos.update'), 403);

        $albums = PhotoAlbum::whereIn('id', $this->selected)->where('is_published', true)->get();

        foreach ($albums as $album) {
            $album->update(['is_published' => false]);
            ActivityLogger::deactivated($album);
        }

        $this->selected = [];
        $message = $albums->isNotEmpty() ? $albums->count().' álbum(ns) despublicado(s).' : 'Nenhum álbum publicado selecionado.';
        $this->dispatch('toast', title: 'Álbuns de Fotos', message: $message, variant: 'warning');
    }

    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('photos.delete'), 403);

        $albums = PhotoAlbum::whereIn('id', $this->selected)->get();

        foreach ($albums as $album) {
            $this->deleteAlbum($album);
        }

        $this->selected = [];
        $this->dispatch('toast', title: 'Álbuns de Fotos', message: $albums->count().' álbum(ns) excluído(s) com sucesso.', variant: 'danger');
    }

    /**
     * Isolada num island (ver photo-album-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function albums()
    {
        return $this->paginateClamped(
            PhotoAlbum::withCount('photos')
                ->when($this->search !== '', fn ($query) => LikeSearch::apply($query, ['title'], $this->search))
                ->latest('event_date')
                ->latest('id')
        );
    }

    #[Computed]
    public function allSelectedOnPage(): bool
    {
        return $this->albums->isNotEmpty() && array_diff($this->albums->pluck('id')->all(), $this->selected) === [];
    }

    /**
     * O modal de edição mora dentro do island (ver photo-album-index.blade.php)
     * pra receber o álbum certo quando "Editar"/"Novo álbum" são clicados —
     * precisa estar acessível via $this-> pelo mesmo motivo de albums()/
     * allSelectedOnPage() acima.
     */
    #[Computed]
    public function editingAlbum(): ?PhotoAlbum
    {
        return $this->editingAlbumId ? PhotoAlbum::find($this->editingAlbumId) : null;
    }

    /**
     * O modal "Ver fotos" (grade com rolagem) também mora dentro do
     * island, pelo mesmo motivo de editingAlbum() acima.
     */
    #[Computed]
    public function viewingAlbum(): ?PhotoAlbum
    {
        return $this->viewingAlbumId ? PhotoAlbum::find($this->viewingAlbumId) : null;
    }

    public function render()
    {
        return view('livewire.admin.photos.photo-album-index', [
            'totalAlbums' => PhotoAlbum::count(),
            'publishedAlbums' => PhotoAlbum::where('is_published', true)->count(),
            'totalPhotos' => Photo::count(),
        ])->layout('layouts.admin', ['title' => 'Fotos']);
    }
}
