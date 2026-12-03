<?php

namespace App\Livewire\Site\Photos;

use App\Livewire\Concerns\TogglesLikes;
use App\Models\PhotoAlbum;
use Livewire\Component;

/**
 * Página de detalhe de um álbum de fotos: exibe as fotos de um álbum
 * publicado.
 */
class PhotoAlbumShow extends Component
{
    use TogglesLikes;

    public PhotoAlbum $album;

    public function mount(PhotoAlbum $album): void
    {
        abort_unless($album->is_published, 404);

        $album->incrementViews();

        $this->album = $album;
    }

    public function toggleLike(): void
    {
        abort_unless($this->album->is_published, 404);

        $this->toggleLikeFor($this->album, auth()->user());
    }

    public function render()
    {
        return view('livewire.site.photos.photo-album-show', [
            'photos' => $this->album->photos,
        ]);
    }
}
