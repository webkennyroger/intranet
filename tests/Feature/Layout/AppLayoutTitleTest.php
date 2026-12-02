<?php

use App\Models\ForumTopic;
use App\Models\User;

test('a site page without a title uses the label of its menu item', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('mural.index'));

    $response->assertSee('<title>Mural — Intranet DPEMT</title>', false);
});

test('a detail page without a title uses the label of the menu item it belongs to', function () {
    $topic = ForumTopic::factory()->create();

    $response = $this->actingAs(User::factory()->create())->get(route('forum.show', $topic));

    $response->assertSee('<title>Fórum — Intranet DPEMT</title>', false);
});

test('a title passed by the page wins over the menu item label', function () {
    config(['sidebar' => [
        ['label' => 'Página Inicial', 'icon' => 'house', 'uri' => '/inicio', 'route' => 'inicio', 'permission' => null],
    ]]);

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertSee('<title>Início — Intranet DPEMT</title>', false)
        ->assertDontSee('Página Inicial — Intranet DPEMT');
});

test('a page outside the menu falls back to the plain site name', function () {
    config(['sidebar' => [
        ['label' => 'Serviços', 'icon' => 'sliders', 'uri' => '/servicos', 'route' => 'services.index', 'permission' => null],
    ]]);

    $response = $this->actingAs(User::factory()->create())->get(route('mural.index'));

    $response->assertSee('<title>Intranet DPEMT</title>', false);
});
