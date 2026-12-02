<?php

use App\Models\User;

test('the site header and sidebar controls that show only an icon have accessible names', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);

    $response = $this->actingAs($user)->get(route('inicio'));

    $response->assertSee('aria-label="Abrir menu"', false)
        ->assertSee('aria-label="Alternar modo escuro"', false)
        ->assertSee('aria-label="Menu do usuário Maria Souza"', false)
        ->assertSee(':aria-label="sidebarCollapsed ? \'Expandir menu\' : \'Recolher menu\'"', false);
});

test('the admin header controls that show only an icon have accessible names', function () {
    $user = actingAsRole('Administrador');

    $response = $this->get(route('dashboard'));

    $response->assertSee('aria-label="Alternar menu lateral"', false)
        ->assertSee('aria-label="Ir para o site"', false)
        ->assertSee('aria-label="Alternar modo escuro"', false)
        ->assertSee('aria-label="Menu do usuário '.$user->name.'"', false);
});

test('the admin header has no search box', function () {
    actingAsRole('Administrador');

    $response = $this->get(route('dashboard'));

    $response->assertDontSeeHtml('placeholder="Buscar..."');
});

test('the site header has a search icon link that reaches the search page on small screens', function () {
    actingAsRole('Defensor');

    $html = $this->get(route('inicio'))->assertOk()->getContent();

    expect($html)->toContain('href="'.route('search').'" aria-label="Buscar" class="md:hidden');
});
