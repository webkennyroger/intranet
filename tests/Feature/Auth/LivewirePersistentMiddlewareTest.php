<?php

use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// O Livewire só reaplica nas atualizações (/livewire/update) o middleware da rota
// que ele conhece como "persistente". Sem registrar o AdminMiddleware e o
// PermissionMiddleware, quem perde a permissão com a tela aberta continua
// disparando ações que não conferem a permissão por conta própria.

/**
 * Carrega a página pela rota real e devolve o snapshot do componente de página.
 */
function snapshotOfPage(string $url): string
{
    $html = test()->get($url)->assertOk()->getContent();

    preg_match('/wire:snapshot="([^"]*)"/', $html, $matches);

    return html_entity_decode($matches[1], ENT_QUOTES);
}

function updateOverHttp(string $snapshot): TestResponse
{
    return test()->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => ['search' => 'ana'], 'calls' => []]],
    ], ['X-Livewire' => '1']);
}

test('a Livewire update is refused once the user loses the permission the page route requires', function () {
    $this->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Gestor de Usuários', 'guard_name' => 'web']);
    $role->givePermissionTo('users.view');
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);

    $snapshot = snapshotOfPage(route('admin.users.index'));

    updateOverHttp($snapshot)->assertOk();

    $role->revokePermissionTo('users.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    // Em produção cada requisição recarrega o usuário; aqui o mesmo objeto (com os papéis já em memória) seria reaproveitado.
    $this->actingAs(User::findOrFail($user->id));
    // Em produção cada requisição sobe uma aplicação nova; aqui o Livewire lembraria que já reaplicou o middleware desta rota.
    app('livewire')->flushState();

    updateOverHttp($snapshot)->assertForbidden();
});

test('a Livewire update keeps working for a user who still has the permission', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('Super Administrador');
    $this->actingAs($user);

    $snapshot = snapshotOfPage(route('admin.users.index'));

    updateOverHttp($snapshot)->assertOk();
    app('livewire')->flushState();
    updateOverHttp($snapshot)->assertOk();
});
