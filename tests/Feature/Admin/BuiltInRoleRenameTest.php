<?php

use App\Livewire\Admin\Roles\RoleIndex;
use App\Services\PermissionManager;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

test('a built-in role cannot be opened for editing', function (string $roleName) {
    actingAsRole('Super Administrador');
    $role = Role::where('name', $roleName)->first();

    Livewire::test(RoleIndex::class)
        ->call('editRole', $role->id)
        ->assertForbidden();
})->with(PermissionManager::BUILT_IN_ROLES);

test('a forged save request cannot rename a built-in role', function (string $roleName) {
    actingAsRole('Super Administrador');
    $role = Role::where('name', $roleName)->first();

    // A tela esconde o botão de editar dos papéis padrão; aqui a requisição
    // forjada aponta direto para o papel e tenta salvá-lo com outro nome.
    Livewire::test(RoleIndex::class)
        ->set('editingRoleId', $role->id)
        ->set('roleName', 'Nome Forjado')
        ->call('saveRole')
        ->assertForbidden();

    expect($role->refresh()->name)->toBe($roleName);
})->with(PermissionManager::BUILT_IN_ROLES);
