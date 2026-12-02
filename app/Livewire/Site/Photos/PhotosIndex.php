<?php

namespace App\Livewire\Site\Photos;

use App\Models\PhotoAlbum;
use App\Models\Video;
use Livewire\Component;

/**
 * Página de Mídias: aba Fotos lista os álbuns publicados, do evento
 * mais recente para o mais antigo; aba Vídeos lista os vídeos
 * institucionais publicados, mais recentes primeiro.
 */
class PhotosIndex extends Component
{
    public function toggleAlbumLike(int $albumId): void
    {
        $album = PhotoAlbum::where('is_published', true)->findOrFail($albumId);
        $user = auth()->user();

        if ($album->isLikedBy($user)) {
            $album->likedByUsers()->detach($user->id);
        } else {
            $album->likedByUsers()->attach($user->id);
        }
    }

    public function toggleVideoLike(int $videoId): void
    {
        $video = Video::where('is_published', true)->findOrFail($videoId);
        $user = auth()->user();

        if ($video->isLikedBy($user)) {
            $video->likedByUsers()->detach($user->id);
        } else {
            $video->likedByUsers()->attach($user->id);
        }
    }

    public function incrementVideoViews(int $videoId): void
    {
        Video::where('is_published', true)->findOrFail($videoId)->incrementViews();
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
