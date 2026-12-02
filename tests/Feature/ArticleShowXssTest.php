<?php

use App\Models\Article;
use App\Models\Comment;
use App\Models\User;

/**
 * O corpo e os campos personalizados dos artigos antigos foram gravados sem
 * limpeza, então a página de leitura precisa se defender na hora de exibir:
 * aqui o conteúdo perigoso entra direto no banco (pela factory), do jeito
 * que já pode estar lá.
 */

/**
 * Artigo publicado com o corpo e os campos personalizados informados.
 *
 * @param  list<array{type: string, label: string, value: string}>|null  $customFields
 */
function showPageArticleWithContent(string $body, ?array $customFields = null): Article
{
    return Article::factory()->create([
        'body' => $body,
        'custom_fields' => $customFields,
        'is_published' => true,
        'published_at' => now(),
    ]);
}

test('the article body is sanitized when rendered and keeps the legitimate text', function () {
    $article = showPageArticleWithContent('<p>Texto legítimo do comunicado</p><script>alert("xss")</script><img src="/storage/foto.jpg" onerror="alert(1)"><a href="javascript:alert(2)">link perigoso</a>');

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertSee('<p>Texto legítimo do comunicado</p>', false)
        ->assertSee('src="/storage/foto.jpg"', false)
        ->assertSee('link perigoso')
        ->assertDontSee('alert("xss")', false)
        ->assertDontSee('onerror', false)
        ->assertDontSee('javascript:alert(2)', false);
});

test('a link custom field is only clickable for http and https addresses', function (string $value, bool $clickable) {
    $article = showPageArticleWithContent('<p>Corpo</p>', [
        ['type' => 'link', 'label' => 'Edital completo', 'value' => $value],
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertSee('Edital completo');

    if ($clickable) {
        $response->assertSee('href="'.$value.'"', false);
    } else {
        expect($response->getContent())->not->toContain('href="'.$value.'"')
            ->not->toMatch('/href\s*=\s*["\']?\s*(?:javascript|data|vbscript):/i');
    }
})->with([
    'https address' => ['https://intranet.test/edital.pdf', true],
    'http address' => ['http://intranet.test/edital.pdf', true],
    'javascript scheme' => ['javascript:alert(1)', false],
    'javascript scheme in mixed case' => ['JaVaScRiPt:alert(1)', false],
    'data scheme' => ['data:text/html,<script>alert(1)</script>', false],
    'address without scheme' => ['www.intranet.test/edital.pdf', false],
]);

test('a text custom field with a javascript address is not turned into a link', function () {
    $article = showPageArticleWithContent('<p>Corpo</p>', [
        ['type' => 'texto', 'label' => 'Observação', 'value' => 'javascript:alert(1)'],
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertSee('Observação');
    expect($response->getContent())->not->toMatch('/href\s*=\s*["\']?\s*javascript:/i');
});

test('the label of a file or image custom field is escaped', function (string $type) {
    $article = showPageArticleWithContent('<p>Corpo</p>', [
        ['type' => $type, 'label' => '<script>alert(3)</script>', 'value' => 'articles/anexo.pdf'],
    ]);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertSee('&lt;script&gt;alert(3)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(3)</script>', false);
})->with(['arquivo', 'imagem']);

test('the body of a comment and the name of its author are escaped', function () {
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()]);
    $author = User::factory()->create(['name' => '<b>Autor</b> Malicioso']);
    Comment::factory()->create(['article_id' => $article->id, 'author_id' => $author->id, 'body' => '<script>alert(4)</script>']);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    $response->assertSee('&lt;script&gt;alert(4)&lt;/script&gt;', false)
        ->assertSee('&lt;b&gt;Autor&lt;/b&gt; Malicioso', false)
        ->assertDontSee('<script>alert(4)</script>', false)
        ->assertDontSee('<b>Autor</b>', false);
});
