<?php

use App\Models\Article;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;

/**
 * Executa o up() da migration de limpeza de curtidas órfãs. O banco do teste
 * já a rodou ao ser montado (vazio); aqui ela roda de novo, depois de
 * criarmos as curtidas órfãs.
 */
function runOrphanedLikesCleanup(): void
{
    $migration = require glob(database_path('migrations/*_delete_orphaned_likes.php'))[0];

    $migration->up();
}

test('the cleanup deletes likes of items that no longer exist and keeps every other like', function () {
    $user = User::factory()->create();
    $keptArticle = Article::factory()->create();
    $removedArticle = Article::factory()->create();
    $keptAlbum = PhotoAlbum::factory()->create();
    $removedAlbum = PhotoAlbum::factory()->create();
    // Ids de vídeo longe dos de artigo e de álbum: uma curtida de vídeo só vale se existir na tabela de vídeos.
    $keptVideo = Video::factory()->create(['id' => 70]);
    $removedVideo = Video::factory()->create(['id' => 71]);

    foreach ([$keptArticle, $removedArticle, $keptAlbum, $removedAlbum, $keptVideo, $removedVideo] as $item) {
        $item->likedByUsers()->attach($user->id);
    }

    $removedArticle->delete();
    $removedAlbum->delete();
    $removedVideo->delete();

    DB::table('likes')->insert([
        ['likeable_type' => 'video', 'likeable_id' => $keptArticle->id, 'user_id' => $user->id],
        ['likeable_type' => 'tipo_legado', 'likeable_id' => 999, 'user_id' => $user->id],
    ]);

    runOrphanedLikesCleanup();

    $this->assertDatabaseHas('likes', ['likeable_type' => 'article', 'likeable_id' => $keptArticle->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $keptAlbum->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'video', 'likeable_id' => $keptVideo->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'tipo_legado', 'likeable_id' => 999]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'article', 'likeable_id' => $removedArticle->id]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $removedAlbum->id]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'video', 'likeable_id' => $removedVideo->id]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'video', 'likeable_id' => $keptArticle->id]);
    $this->assertDatabaseCount('likes', 4);
});

test('the cleanup changes nothing when every like still points to an existing item', function () {
    $user = User::factory()->create();
    $article = Article::factory()->create();
    $article->likedByUsers()->attach($user->id);

    runOrphanedLikesCleanup();

    $this->assertDatabaseHas('likes', ['likeable_type' => 'article', 'likeable_id' => $article->id, 'user_id' => $user->id]);
    $this->assertDatabaseCount('likes', 1);
});
