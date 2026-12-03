<?php

use App\Models\User;
use Database\Seeders\AclSeeder;

/**
 * A tela de login no navegador de verdade. O formulário de e-mail e senha (o
 * acesso do Super Administrador) fica recolhido sob o botão do login
 * institucional, e isso depende do Alpine ligado ao Livewire ($wire.entangle):
 * só com JavaScript rodando dá para provar que ele começa fechado, abre ao
 * clique e entra de fato.
 */
test('the password form starts collapsed under the institutional login, opens on demand and logs the Super Administrador in', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create(['email' => 'raiz@defensoria.test']);
    $user->assignRole('Super Administrador');

    // Caminho relativo (não route()): ver o comentário em ArticleEditorFeaturesTest.
    $page = visit('/login');

    $page->assertSee('Entrar com a conta institucional')
        ->assertScript("getComputedStyle(document.getElementById('admin-password-form')).display === 'none'");

    $page->click('text=Acesso do administrador (e-mail e senha)')
        ->assertVisible('#email')
        ->fill('#email', $user->email)
        ->fill('#password', 'password')
        ->click('#admin-password-form button[type="submit"]')
        ->wait(2)
        ->assertPathIs('/dashboard')
        ->assertNoJavascriptErrors();
});

test('a wrong password keeps the form open and shows the error banner', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create(['email' => 'raiz@defensoria.test']);
    $user->assignRole('Super Administrador');

    $page = visit('/login');

    $page->click('text=Acesso do administrador (e-mail e senha)')
        ->fill('#email', $user->email)
        ->fill('#password', 'senha-errada')
        ->click('#admin-password-form button[type="submit"]')
        ->wait(1);

    $page->assertSee('E-mail ou senha inválidos.')
        ->assertVisible('#email')
        ->assertPathIs('/login')
        ->assertNoJavascriptErrors();
});
