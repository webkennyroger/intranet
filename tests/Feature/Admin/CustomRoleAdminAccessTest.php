<?php

use App\Models\User;
use App\Services\PermissionManager;
use Database\Seeders\AclSeeder;
use Spatie\Permission\Models\Role;

/**
 * Cria um usuário com o papel personalizado "Redator", que recebe só as
 * permissões informadas (as permissões do sistema são semeadas antes).
 *
 * @param  array<int, string>  $permissions
 */
function userWithCustomRole(array $permissions): User
{
    test()->seed(AclSeeder::class);

    $role = Role::create(['name' => 'Redator', 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('a custom role with a view permission can open the admin pages of that module', function (string $routeName) {
    $this->actingAs(userWithCustomRole(['articles.view']))
        ->get(route($routeName))
        ->assertOk();
})->with([
    'dashboard' => 'dashboard',
    'articles list' => 'admin.articles.index',
]);

test('a custom role cannot open the admin pages of modules it has no permission for', function () {
    $this->actingAs(userWithCustomRole(['articles.view']))
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('a custom role without any module view permission is forbidden from the admin area', function (array $permissions) {
    $this->actingAs(userWithCustomRole($permissions))
        ->get(route('dashboard'))
        ->assertForbidden();
})->with([
    'no permissions at all' => [[]],
    'write permissions without view' => [['articles.create', 'articles.update', 'articles.delete']],
    'roles.manage alone' => [['roles.manage']],
]);

test('a user with no role at all is forbidden from the admin area', function () {
    $this->seed(AclSeeder::class);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertForbidden();
});

test('the Super Administrador role always opens the admin area, even if it lost its permissions', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::create(['name' => PermissionManager::SUPER_ADMIN_ROLE, 'guard_name' => 'web']));

    expect(PermissionManager::canAccessAdmin($user))->toBeTrue();
});

// O login normal é o institucional (SSO): é o retorno do Keycloak que decide o
// destino. A senha local só existe para o Super Administrador, que sempre entra
// no painel.
test('login sends a custom role to the dashboard only when it has a view permission', function (array $permissions, string $destination) {
    $user = userWithCustomRole($permissions);
    fakeKeycloakIdentity(['id' => 'kc-redator', 'email' => $user->email]);

    $this->get(route('sso.callback'))->assertRedirect(route($destination));

    $this->assertAuthenticatedAs($user);
})->with([
    'with a view permission' => [['articles.view'], 'dashboard'],
    'without any view permission' => [[], 'inicio'],
]);
