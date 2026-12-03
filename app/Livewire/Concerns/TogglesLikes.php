<?php

namespace App\Livewire\Concerns;

use App\Models\Article;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Ponto único para curtir/descurtir (artigos, álbuns e vídeos): alterna a
 * curtida do usuário. A tabela `likes` tem índice único (tipo, id, usuário),
 * então um duplo clique em duas abas faz o segundo `attach` violar o índice;
 * essa violação é tratada como "já curtido", em vez de virar erro 500.
 */
trait TogglesLikes
{
    protected function toggleLikeFor(Article|PhotoAlbum|Video $likeable, User $user): void
    {
        if ($likeable->isLikedBy($user)) {
            $likeable->likedByUsers()->detach($user->id);

            return;
        }

        try {
            $likeable->likedByUsers()->attach($user->id);
        } catch (UniqueConstraintViolationException) {
            // Outra aba curtiu no mesmo instante: o estado final é o mesmo.
        }
    }
}
