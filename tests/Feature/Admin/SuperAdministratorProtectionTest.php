<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\Users\UserForm;
use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use App\Services\PermissionManager;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Cria e autentica um usuário com o papel personalizado "Gestor de Pessoas",
 * que tem só as permissões de usuários informadas (por padrão, todas) — quem
 * tentaria a escalada de privilégio: acessa a tela e altera usuários, mas não
 * é Super Administrador. As permissões do sistema são semeadas antes.
 *
 * @param  array<int, string>  $permissions
 */
function actingAsUserManager(array $permissions = ['users.view', 'users.create', 'users.update', 'users.delete']): User
{
    test()->seed(AclSeeder::class);

    $role = Role::create(['name' => 'Gestor de Pessoas', 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    $manager = User::factory()->create();
    $manager->assignRole($role);
    test()->actingAs($manager);

    return $manager;
}

test('forbids a user who is not a Super Administrador from promoting themselves through the form', function () {
    $manager = actingAsUserManager();

    Livewire::test(UserForm::class, ['user' => $manager])
        ->set('role', PermissionManager::SUPER_ADMIN_ROLE)
        ->call('save')
        ->assertForbidden();

    expect($manager->refresh()->isSuperAdmin())->toBeFalse()
        ->and($manager->hasRole('Gestor de Pessoas'))->toBeTrue();
});

test('forbids a user who is not a Super Administrador from promoting another user through the form', function () {
    actingAsUserManager();
    $target = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserForm::class, ['user' => $target])
        ->set('role', PermissionManager::SUPER_ADMIN_ROLE)
        ->call('save')
        ->assertForbidden();

    expect($target->refresh()->isSuperAdmin())->toBeFalse()
        ->and($target->hasRole('Defensor'))->toBeTrue();
});

test('forbids a user who is not a Super Administrador from creating a Super Administrador', function () {
    actingAsUserManager();

    Livewire::test(UserForm::class)
        ->set('name', 'Novo Chefe')
        ->set('username', 'novo.chefe')
        ->set('email', 'novo.chefe@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', PermissionManager::SUPER_ADMIN_ROLE)
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'novo.chefe@defensoria.am.gov.br']);
});

test('forbids editing the account of a Super Administrador through the form, whether it keeps or changes their role', function (string $role) {
    actingAsUserManager();
    $superAdmin = User::factory()->create(['name' => 'Chefe Original'])->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $originalPassword = $superAdmin->password;

    Livewire::test(UserForm::class, ['user' => $superAdmin])
        ->set('name', 'Nome Trocado')
        ->set('password', 'senha-do-invasor-123')
        ->set('role', $role)
        ->call('save')
        ->assertForbidden();

    expect($superAdmin->refresh()->name)->toBe('Chefe Original')
        ->and($superAdmin->password)->toBe($originalPassword)
        ->and($superAdmin->isSuperAdmin())->toBeTrue();
})->with([PermissionManager::SUPER_ADMIN_ROLE, 'Defensor']);

test('forbids opening the edit form of a Super Administrador', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(UserIndex::class)->call('edit', $superAdmin->id)->assertForbidden();
});

test('forbids a user who is not a Super Administrador from promoting themselves through the inline role select', function () {
    $manager = actingAsUserManager();

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$manager->id}", PermissionManager::SUPER_ADMIN_ROLE)
        ->call('changeRole', $manager->id)
        ->assertForbidden();

    expect($manager->refresh()->isSuperAdmin())->toBeFalse();
});

test('forbids a user who is not a Super Administrador from promoting another user through the inline role select', function () {
    actingAsUserManager();
    $target = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$target->id}", PermissionManager::SUPER_ADMIN_ROLE)
        ->call('changeRole', $target->id)
        ->assertForbidden();

    expect($target->refresh()->isSuperAdmin())->toBeFalse();
});

test('forbids changing the role of a Super Administrador through the inline role select', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$superAdmin->id}", 'Defensor')
        ->call('changeRole', $superAdmin->id)
        ->assertForbidden();

    expect($superAdmin->refresh()->isSuperAdmin())->toBeTrue();
});

test('forbids blocking or deleting a Super Administrador', function (string $action) {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(UserIndex::class)->call($action, $superAdmin->id)->assertForbidden();

    expect($superAdmin->refresh()->isActive())->toBeTrue();
    $this->assertNotSoftDeleted($superAdmin);
})->with(['toggleBlock', 'delete']);

test('forbids unblocking a blocked Super Administrador', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create(['status' => UserStatus::Blocked])->assignRole(PermissionManager::SUPER_ADMIN_ROLE);

    Livewire::test(UserIndex::class)->call('toggleBlock', $superAdmin->id)->assertForbidden();

    expect($superAdmin->refresh()->isActive())->toBeFalse();
});

test('forbids restoring a deleted Super Administrador', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $superAdmin->delete();

    Livewire::test(UserIndex::class)->call('restore', $superAdmin->id)->assertForbidden();

    $this->assertSoftDeleted($superAdmin);
});

test('bulk blocking skips Super Administrador accounts but still blocks the other selected users', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $regular = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->set('selected', [$superAdmin->id, $regular->id])
        ->call('bulkBlock')
        ->assertDispatched('toast', title: 'Usuários', message: '1 usuário(s) bloqueado(s). 1 ignorado(s) (própria conta ou Super Administrador protegido).', variant: 'warning');

    expect($superAdmin->refresh()->isActive())->toBeTrue()
        ->and($regular->refresh()->isActive())->toBeFalse();
});

test('bulk unblocking skips Super Administrador accounts but still unblocks the other selected users', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create(['status' => UserStatus::Blocked])->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $regular = User::factory()->create(['status' => UserStatus::Blocked])->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->set('selected', [$superAdmin->id, $regular->id])
        ->call('bulkUnblock')
        ->assertDispatched('toast', title: 'Usuários', message: '1 usuário(s) desbloqueado(s).', variant: 'success');

    expect($superAdmin->refresh()->isActive())->toBeFalse()
        ->and($regular->refresh()->isActive())->toBeTrue();
});

test('bulk deleting skips Super Administrador accounts but still deletes the other selected users', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $regular = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->set('selected', [$superAdmin->id, $regular->id])
        ->call('bulkDelete')
        ->assertDispatched('toast', title: 'Usuários', message: '1 usuário(s) excluído(s). 1 ignorado(s) (própria conta ou Super Administrador protegido).', variant: 'danger');

    $this->assertNotSoftDeleted($superAdmin);
    $this->assertSoftDeleted($regular);
});

test('hides the Super Administrador role from the role selects of a user who is not a Super Administrador', function () {
    actingAsUserManager();
    User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserForm::class)->assertDontSeeHtml('value="'.PermissionManager::SUPER_ADMIN_ROLE.'"');

    // A lista traz o select de cada linha editável e também o formulário do modal.
    Livewire::test(UserIndex::class)
        ->assertSeeHtml('wire:change="changeRole(')
        ->assertDontSeeHtml('value="'.PermissionManager::SUPER_ADMIN_ROLE.'"');
});

test('offers the Super Administrador role in the role selects to a Super Administrador', function () {
    actingAsRole(PermissionManager::SUPER_ADMIN_ROLE);
    User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserForm::class)->assertSeeHtml('value="'.PermissionManager::SUPER_ADMIN_ROLE.'"');

    Livewire::test(UserIndex::class)->assertSeeHtml('<option value="'.PermissionManager::SUPER_ADMIN_ROLE.'"');
});

test('shows a Super Administrador row without any action to a user who is not one', function () {
    actingAsUserManager();
    $superAdmin = User::factory()->create(['name' => 'Chefe Supremo'])->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $regular = User::factory()->create(['name' => 'Pessoa Comum'])->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->assertSee('Chefe Supremo')
        ->assertDontSeeHtml([
            'wire:click="edit('.$superAdmin->id.')"',
            'wire:change="changeRole('.$superAdmin->id.')"',
            '$wire.toggleBlock('.$superAdmin->id.')',
            '$wire.delete('.$superAdmin->id.')',
            'value="'.$superAdmin->id.'"',
        ])
        ->assertSeeHtml([
            'wire:click="edit('.$regular->id.')"',
            'wire:change="changeRole('.$regular->id.')"',
            '$wire.toggleBlock('.$regular->id.')',
            '$wire.delete('.$regular->id.')',
            'value="'.$regular->id.'"',
        ]);
});

test('a Super Administrador can promote a user to Super Administrador through the form', function () {
    actingAsRole(PermissionManager::SUPER_ADMIN_ROLE);
    $target = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserForm::class, ['user' => $target])
        ->set('role', PermissionManager::SUPER_ADMIN_ROLE)
        ->call('save')
        ->assertHasNoErrors();

    expect($target->refresh()->isSuperAdmin())->toBeTrue();
});

test('a Super Administrador can promote a user to Super Administrador through the inline role select', function () {
    actingAsRole(PermissionManager::SUPER_ADMIN_ROLE);
    $target = User::factory()->create()->assignRole('Defensor');

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$target->id}", PermissionManager::SUPER_ADMIN_ROLE)
        ->call('changeRole', $target->id)
        ->assertHasNoErrors();

    expect($target->refresh()->isSuperAdmin())->toBeTrue();
});

test('a Super Administrador can block, delete and restore another Super Administrador', function () {
    actingAsRole(PermissionManager::SUPER_ADMIN_ROLE);
    $other = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);

    $index = Livewire::test(UserIndex::class)->call('toggleBlock', $other->id);
    expect($other->refresh()->isActive())->toBeFalse();

    $index->call('delete', $other->id);
    $this->assertSoftDeleted($other);

    $index->call('restore', $other->id)->assertHasNoErrors();
    $this->assertNotSoftDeleted($other);
});
