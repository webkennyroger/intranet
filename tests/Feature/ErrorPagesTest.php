<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('an unknown URL returns the 404 page in Portuguese', function () {
    $this->get('/rota-inexistente')
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertSee('Voltar ao início');
});

test('a forbidden page returns the 403 page in Portuguese', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertForbidden()
        ->assertSee('Acesso negado');
});

test('server errors and maintenance render their pages in Portuguese', function (int $status, string $title) {
    Route::get('/teste-de-erro/{status}', fn (int $status) => abort($status));

    $this->get("/teste-de-erro/{$status}")
        ->assertStatus($status)
        ->assertSee($title);
})->with([
    '500' => [500, 'Erro no servidor'],
    '503' => [503, 'Serviço indisponível'],
]);

test('a CSRF token mismatch on a regular web request redirects to the login page with a notice', function () {
    // O token CSRF só é verificado fora do ambiente de testes.
    app()->detectEnvironment(fn () => 'production');

    $this->post(route('logout'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Sua sessão expirou. Entre novamente.');
});

test('the login page shows the expired session notice', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->followingRedirects()
        ->post(route('logout'))
        ->assertSee('Sua sessão expirou. Entre novamente.');
});

test('a CSRF token mismatch on a Livewire request keeps the 419 page for the Livewire client', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->withHeaders(['X-Livewire' => '1'])
        ->post(route('logout'))
        ->assertStatus(419)
        ->assertSee('Sessão expirada');
});

test('a CSRF token mismatch on a JSON request is not redirected to the login page', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->postJson(route('logout'))->assertStatus(419);
});
