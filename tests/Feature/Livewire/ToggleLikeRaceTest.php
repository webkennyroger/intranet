<?php

use App\Livewire\Concerns\TogglesLikes;
use App\Livewire\Site\Mural\MuralIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;

/*
 * Curtir tem corrida: o índice único (tipo, id, usuário) de `likes` faz o segundo
 * `attach` de um duplo clique em duas abas violar o índice. O toggle compartilhado
 * trata isso como "já curtido" em vez de erro 500.
 */

/**
 * Componente mínimo que só usa o trait de curtidas.
 */
function likeToggler(): object
{
    return new class
    {
        use TogglesLikes;

        public function toggle(Article|PhotoAlbum|Video $likeable, User $user): void
        {
            $this->toggleLikeFor($likeable, $user);
        }
    };
}

/**
 * O modelo "enxerga" a curtida como ausente (a leitura de outra aba ainda não
 * tinha visto a gravação), mas a linha já existe na tabela.
 */
function likeAlreadyInserted(Article|PhotoAlbum|Video $model, User $user): Article|PhotoAlbum|Video
{
    $model->likedByUsers()->attach($user->id);

    $stale = Mockery::mock($model)->makePartial();
    $stale->shouldReceive('isLikedBy')->andReturn(false);

    return $stale;
}

test('curtir duas vezes ao mesmo tempo não dá erro e mantém uma curtida só', function (string $factory) {
    $user = User::factory()->create();
    $model = $factory::factory()->create();
    $stale = likeAlreadyInserted($model, $user);

    likeToggler()->toggle($stale, $user);

    expect(DB::table('likes')->where('user_id', $user->id)->count())->toBe(1);
})->with([
    'artigo' => Article::class,
    'álbum' => PhotoAlbum::class,
    'vídeo' => Video::class,
]);

test('o toggle curte e descurte normalmente', function () {
    $user = User::factory()->create();
    $article = Article::factory()->create();
    $toggler = likeToggler();

    $toggler->toggle($article, $user);
    expect($article->isLikedBy($user))->toBeTrue();

    $toggler->toggle($article, $user);
    expect($article->isLikedBy($user))->toBeFalse();
});

test('o Mural curte pelo ponto único do toggle', function () {
    actingAsRole('Defensor');
    $category = Category::firstOrCreate(['slug' => 'mural'], ['name' => 'Mural']);
    $article = Article::factory()->hasAttached($category)->create(['is_published' => true, 'published_at' => now()->subMinute()]);

    Livewire\Livewire::test(MuralIndex::class)->call('toggleLike', $article->id)->assertOk();

    expect(DB::table('likes')->where('likeable_id', $article->id)->count())->toBe(1);
});
