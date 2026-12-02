<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'permission:modulo-novo.view'])
        ->get('/_teste-permissao', fn () => 'liberado');
});

test('a route guarded by a permission that does not exist yet answers 403 instead of a server error', function () {
    $this->actingAs(User::factory()->create())
        ->get('/_teste-permissao')
        ->assertForbidden();
});

test('a user that holds the permission passes the permission middleware', function () {
    Permission::create(['name' => 'modulo-novo.view']);
    $user = User::factory()->create();
    $user->givePermissionTo('modulo-novo.view');

    $this->actingAs($user)
        ->get('/_teste-permissao')
        ->assertOk()
        ->assertSee('liberado');
});

test('a user without the permission is forbidden even when the permission exists', function () {
    Permission::create(['name' => 'modulo-novo.view']);

    $this->actingAs(User::factory()->create())
        ->get('/_teste-permissao')
        ->assertForbidden();
});
