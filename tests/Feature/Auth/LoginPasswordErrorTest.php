<?php

use App\Enums\UserStatus;
use App\Livewire\Site\Auth\Login;
use App\Models\User;
use Livewire\Livewire;

test('invalid credentials show the same generic message whether the e-mail exists or not', function (string $email) {
    User::factory()->create(['email' => 'ana@defensoria.am.gov.br']);

    Livewire::test(Login::class)
        ->set('email', $email)
        ->set('password', 'senha-errada')
        ->call('submit')
        ->assertSee('E-mail ou senha inválidos.');
})->with([
    'unknown e-mail' => 'ninguem@defensoria.am.gov.br',
    'wrong password' => 'ana@defensoria.am.gov.br',
]);

test('a blocked account shows the blocked message instead of the invalid credentials one', function () {
    $user = User::factory()->create(['status' => UserStatus::Blocked]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('submit')
        ->assertSee('Sua conta está bloqueada. Procure o administrador.')
        ->assertDontSee('E-mail ou senha inválidos.');
});

test('invalid input shows the validation message in Portuguese', function (string $email, string $password, string $message) {
    Livewire::test(Login::class)
        ->set('email', $email)
        ->set('password', $password)
        ->call('submit')
        ->assertSee($message);
})->with([
    'empty e-mail' => ['', 'password', 'O campo e-mail é obrigatório.'],
    'malformed e-mail' => ['isso-nao-e-email', 'password', 'O campo e-mail deve ser um endereço de e-mail válido.'],
    'empty password' => ['ana@defensoria.am.gov.br', '', 'O campo senha é obrigatório.'],
    'short password' => ['ana@defensoria.am.gov.br', '123', 'O campo senha deve ter pelo menos 6 caracteres.'],
]);

test('the credentials error is rendered once, in the banner at the top of the card, announced as an alert', function () {
    $user = User::factory()->create(['email' => 'ana@defensoria.am.gov.br']);

    $html = Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-errada')
        ->call('submit')
        ->html();

    expect(substr_count($html, 'E-mail ou senha inválidos.'))->toBe(1)
        ->and(substr_count($html, 'role="alert"'))->toBe(1);
});

test('the password form stays open after a failed attempt so the person can try again', function () {
    Livewire::test(Login::class)
        ->assertSet('showPasswordForm', false)
        ->set('email', 'ana@defensoria.am.gov.br')
        ->set('password', 'senha-errada')
        ->call('submit')
        ->assertSet('showPasswordForm', true);
});
