<?php

use App\Livewire\Site\Mural\ArticleShow;
use App\Models\Article;
use App\Models\Category;
use App\Models\Comment;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Livewire\Livewire;

/**
 * Usuários usam soft delete, então o autor excluído some das consultas
 * normais. Os artigos e comentários dele continuam no ar, e as páginas do
 * site mostram "Usuário removido" no lugar do nome em vez de quebrar.
 */

/**
 * Artigo publicado numa das categorias padrão (pelo slug), escrito por um
 * usuário que já foi excluído.
 */
function siteArticleOfDeletedAuthor(string $categorySlug = 'mural'): Article
{
    test()->seed(CategorySeeder::class);
    $author = User::factory()->create(['name' => 'Maria Autora']);
    $article = Article::factory()
        ->hasAttached(Category::where('slug', $categorySlug)->first())
        ->create(['author_id' => $author->id, 'title' => 'Artigo do autor excluído', 'is_published' => true, 'published_at' => now()]);

    $author->delete();

    return $article;
}

test('the article page shows "Usuário removido" as the author when the author was deleted', function () {
    $article = siteArticleOfDeletedAuthor();

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertOk()
        ->assertSee('Artigo do autor excluído')
        ->assertSee('Usuário removido')
        ->assertDontSee('Maria Autora');
});

test('the article page keeps the comments and replies of deleted users, shown as "Usuário removido"', function () {
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()]);
    $commenter = User::factory()->create(['name' => 'Carlos Comentarista']);
    $replier = User::factory()->create(['name' => 'Rita Respondona']);
    $comment = Comment::factory()->create(['article_id' => $article->id, 'author_id' => $commenter->id, 'body' => 'Comentário de quem saiu']);
    Comment::factory()->create(['article_id' => $article->id, 'parent_id' => $comment->id, 'author_id' => $replier->id, 'body' => 'Resposta de quem saiu']);
    $commenter->delete();
    $replier->delete();

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertOk()
        ->assertSee('Comentário de quem saiu')
        ->assertSee('Resposta de quem saiu')
        ->assertSee('Usuário removido')
        ->assertDontSee('Carlos Comentarista')
        ->assertDontSee('Rita Respondona');
});

test('a reader can still like and comment on an article whose author was deleted', function () {
    $article = siteArticleOfDeletedAuthor();
    $reader = User::factory()->create();
    $this->actingAs($reader);

    Livewire::test(ArticleShow::class, ['article' => $article])
        ->set('newComment', 'Continua valendo')
        ->call('addComment')
        ->call('toggleLike')
        ->assertSee('Usuário removido');

    expect($article->comments)->toHaveCount(1)
        ->and($article->isLikedBy($reader))->toBeTrue();
});

test('the article lists keep listing an article whose author was deleted', function (string $routeName, string $categorySlug, array $routeParameters, bool $showsAuthor) {
    siteArticleOfDeletedAuthor($categorySlug);

    $response = $this->actingAs(User::factory()->create())->get(route($routeName, $routeParameters));

    $response->assertOk()->assertSee('Artigo do autor excluído');

    if ($showsAuthor) {
        $response->assertSee('Usuário removido')->assertDontSee('Maria Autora');
    }
})->with([
    'mural' => ['mural.index', 'mural', [], false],
    'tag' => ['mural.tag', 'mural', ['tag' => 'Mural'], false],
    'notícias' => ['noticias.index', 'noticia', [], true],
    'sos' => ['sos.index', 'sos-dpemt', [], true],
]);
