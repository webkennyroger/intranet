<?php

use App\Enums\UserStatus;
use App\Livewire\Site\Auth\Login;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

test('a user with correct credentials and active status can log in and lands on the site when they have no admin role', function () {
    $user = User::factory()->create([
        'email' => 'ana@defensoria.am.gov.br',
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Active,
    ]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertRedirect(route('inicio'));

    $this->assertAuthenticatedAs($user);
});

test('a user with an admin role lands on the admin dashboard after login', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create([
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('Administrador');

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertRedirect(route('dashboard'));
});

test('logging in records the last login timestamp', function () {
    $user = User::factory()->create([
        'email' => 'ana@defensoria.am.gov.br',
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Active,
        'last_login_at' => null,
    ]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'senha-correta')
        ->call('submit');

    expect($user->refresh()->last_login_at)->not->toBeNull();
});

test('a user with the wrong password cannot log in', function () {
    User::factory()->create([
        'email' => 'ana@defensoria.am.gov.br',
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Active,
    ]);

    Livewire::test(Login::class)
        ->set('email', 'ana@defensoria.am.gov.br')
        ->set('password', 'senha-errada')
        ->call('submit')
        ->assertHasErrors('email');

    $this->assertGuest();
});

test('a blocked user cannot log in even with the correct password', function () {
    User::factory()->create([
        'email' => 'bloqueado@defensoria.am.gov.br',
        'password' => bcrypt('senha-correta'),
        'status' => UserStatus::Blocked,
    ]);

    Livewire::test(Login::class)
        ->set('email', 'bloqueado@defensoria.am.gov.br')
        ->set('password', 'senha-correta')
        ->call('submit')
        ->assertHasErrors('email');

    $this->assertGuest();
});

test('logout ends the session and redirects to login', function () {
    $user = User::factory()->create(['status' => UserStatus::Active]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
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
