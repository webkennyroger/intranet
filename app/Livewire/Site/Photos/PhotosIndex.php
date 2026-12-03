<?php

namespace App\Livewire\Site\Photos;

use App\Livewire\Concerns\TogglesLikes;
use App\Models\PhotoAlbum;
use App\Models\Video;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * Página de Mídias: aba Fotos lista os álbuns publicados, do evento
 * mais recente para o mais antigo; aba Vídeos lista os vídeos
 * institucionais publicados, mais recentes primeiro.
 */
class PhotosIndex extends Component
{
    use TogglesLikes;

    public function toggleAlbumLike(int $albumId): void
    {
        $album = PhotoAlbum::where('is_published', true)->findOrFail($albumId);

        $this->toggleLikeFor($album, auth()->user());
    }

    public function toggleVideoLike(int $videoId): void
    {
        $video = Video::where('is_published', true)->findOrFail($videoId);

        $this->toggleLikeFor($video, auth()->user());
    }

    /**
     * Só vídeos publicados (o id vem do cliente) e, por usuário e vídeo, uma
     * visualização a cada 5 minutos: repetir a chamada não infla o contador.
     */
    public function incrementVideoViews(int $videoId): void
    {
        $video = Video::where('is_published', true)->findOrFail($videoId);

        $key = 'video-view:'.auth()->id().':'.$video->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            return;
        }

        RateLimiter::hit($key, 300);
        $video->incrementViews();
    }

    /**
     * As curtidas (total e "curti este") vêm junto da consulta dos cards, em
     * vez de uma consulta por card dentro do loop da view.
     */
    public function render()
    {
        $likedByMe = fn ($query) => $query->where('likes.user_id', auth()->id());

        return view('livewire.site.photos.photos-index', [
            'albums' => PhotoAlbum::where('is_published', true)
                ->withCount(['photos', 'likedByUsers'])
                ->withExists(['likedByUsers as liked_by_me' => $likedByMe])
                ->latest('event_date')
                ->get(),
            'videos' => Video::where('is_published', true)
                ->withCount('likedByUsers')
                ->withExists(['likedByUsers as liked_by_me' => $likedByMe])
                ->latest()
                ->get(),
        ]);
    }
}
