<?php

use App\Models\Article;
use App\Models\ForumTopic;
use App\Models\PhotoAlbum;
use App\Models\User;
use Dom\HTMLDocument;

/**
 * Hrefs dos itens marcados como página atual (aria-current) nos menus
 * laterais da página — o realce visual do item ativo vem junto com esse
 * atributo, nos dois menus.
 *
 * @return list<string>
 */
function sidebarActiveHrefs(string $html): array
{
    $hrefs = [];

    foreach (HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelectorAll('aside a[aria-current="page"]') as $link) {
        $hrefs[] = $link->getAttribute('href');
    }

    return $hrefs;
}

test('the site menu highlights Mural on its own page', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('mural.index'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('mural.index')]);
});

test('the site menu highlights Mural on an article page', function () {
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()->subMinute()]);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.show', $article));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('mural.index')]);
});

test('the site menu highlights Mural on a tag page', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('mural.tag', 'Mural'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('mural.index')]);
});

test('the site menu highlights Fórum on a topic page', function () {
    $topic = ForumTopic::factory()->create();

    $response = $this->actingAs(User::factory()->create())->get(route('forum.show', $topic));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('forum.index')]);
});

test('the site menu highlights Mídias on a photo album page', function () {
    $album = PhotoAlbum::factory()->create();

    $response = $this->actingAs(User::factory()->create())->get(route('photos.show', $album));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('photos.index')]);
});

test('the site menu highlights nothing when no item matches the page', function () {
    config(['sidebar' => [
        ['label' => 'Serviços', 'icon' => 'sliders', 'uri' => '/servicos', 'route' => 'services.index', 'permission' => null],
    ]]);

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([]);
});

test('an item with match patterns is highlighted only by them', function (string $routeName, bool $highlighted) {
    config(['sidebar' => [
        ['label' => 'Comunicados', 'icon' => 'bullhorn', 'uri' => '/mural', 'route' => 'mural.index', 'match' => ['noticias.*'], 'permission' => null],
    ]]);

    $response = $this->actingAs(User::factory()->create())->get(route($routeName));

    expect(sidebarActiveHrefs($response->getContent()))->toBe($highlighted ? [route('mural.index')] : []);
})->with([
    'a route listed in match' => ['noticias.index', true],
    'the own route of the item, when match does not list it' => ['mural.index', false],
]);

test('the admin menu highlights Notícias on the article create page', function () {
    actingAsRole('Administrador');

    $response = $this->get(route('admin.articles.create'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('admin.articles.index')]);
});

test('the admin menu highlights Notícias on the article edit page', function () {
    actingAsRole('Administrador');
    $article = Article::factory()->create();

    $response = $this->get(route('admin.articles.edit', $article));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('admin.articles.index')]);
});

test('the admin menu highlights an item whose route has no index suffix only on that route', function () {
    actingAsRole('Super Administrador');

    $response = $this->get(route('admin.appearance.edit'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('admin.appearance.edit')]);
});

test('the admin menu highlights Painel on the dashboard', function () {
    actingAsRole('Administrador');

    $response = $this->get(route('dashboard'));

    expect(sidebarActiveHrefs($response->getContent()))->toBe([route('dashboard')]);
});
