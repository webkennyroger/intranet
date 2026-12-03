<?php

use App\Enums\UserStatus;
use App\Livewire\Site\Auth\Login;
use App\Models\User;
use App\Services\PermissionManager;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

/**
 * Cria um usuário ativo com a senha "senha-correta". Com $role, semeia os papéis
 * e o atribui; sem ele, a conta fica sem papel nenhum.
 */
function loginUser(?string $role = null, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'email' => 'ana@defensoria.am.gov.br',
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Active,
    ], $attributes));

    if ($role !== null) {
        test()->seed(AclSeeder::class);
        $user->assignRole($role);
    }

    return $user;
}

test('the Super Administrador logs in with e-mail and password and lands on the admin dashboard', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('only the Super Administrador may use the password form: every other account is sent to the institutional login', function (?string $role) {
    $user = loginUser($role);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertHasErrors('login')
        ->assertSee('Sua conta entra pelo login institucional')
        ->assertNoRedirect();

    $this->assertGuest();
    expect($user->refresh()->last_login_at)->toBeNull();
})->with([
    'no role at all' => [null],
    'Administrador' => ['Administrador'],
    'Defensor' => ['Defensor'],
]);

test('logging in records the last login timestamp', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE, ['last_login_at' => null]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit');

    expect($user->refresh()->last_login_at)->not->toBeNull();
});

test('a user with the wrong password cannot log in', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-errada')
        ->call('submit')
        ->assertHasErrors('login');

    $this->assertGuest();
});

test('a blocked Super Administrador cannot log in even with the correct password', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE, ['status' => UserStatus::Blocked]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertHasErrors('login');

    $this->assertGuest();
});

test('after five failed attempts the password form locks out further tries, even with the right password', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE);

    $component = Livewire::test(Login::class)->set('email', $user->email);

    foreach (range(1, 5) as $attempt) {
        $component->set('password', 'senha-errada')->call('submit')->assertHasErrors('login');
    }

    $component->set('password', 'senha-correta')
        ->call('submit')
        ->assertHasErrors('login')
        ->assertSee('Muitas tentativas de login');

    $this->assertGuest();
});

test('trying a different e-mail on every attempt is still stopped by the limit per IP', function () {
    $user = loginUser(PermissionManager::SUPER_ADMIN_ROLE);

    $component = Livewire::test(Login::class);

    foreach (range(1, 20) as $attempt) {
        $component->set('email', "alvo{$attempt}@defensoria.test")->set('password', 'senha-errada')->call('submit')->assertHasErrors('login');
    }

    // Um e-mail nunca tentado antes, com a senha certa: o teto do IP já foi atingido.
    $component->set('email', $user->email)->set('password', 'senha-correta')
        ->call('submit')
        ->assertSee('Muitas tentativas de login');

    $this->assertGuest();
});

test('logout ends the session and redirects to login', function () {
    $user = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a guest cannot call logout', function () {
    $this->post(route('logout'))->assertRedirect(route('login'));
});

test('a logged-in user without admin access who opens the login page goes to the site instead of a forbidden dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('login'))
        ->assertRedirect(route('inicio'));
});

test('a logged-in user with admin access who opens the login page goes to the dashboard', function () {
    actingAsRole('Administrador');

    $this->get(route('login'))
        ->assertRedirect(route('dashboard'));
});
