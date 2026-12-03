<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\Users\UserForm;
use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

test('a Super Administrador can view the user management page', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertStatus(200)
        ->assertSeeLivewire(UserIndex::class);
});

test('a Defensor is forbidden from the user management page', function () {
    $this->seed(AclSeeder::class);

    $defensor = User::factory()->create();
    $defensor->assignRole('Defensor');

    $this->actingAs($defensor)
        ->get(route('admin.users.index'))
        ->assertStatus(403);
});

test('an Administrador is forbidden from the user management page', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Administrador');

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertStatus(403);
});

test('the list shows every user with their role badge', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create(['name' => 'Carla Souza']);
    $admin->assignRole('Super Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->assertSee('Carla Souza');
});

test('deleting the sole Super Administrador is blocked', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('delete', $admin->id)
        ->assertHasErrors();

    expect(User::find($admin->id))->not->toBeNull();
});

test('an admin cannot delete their own account', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $second = User::factory()->create();
    $second->assignRole('Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('delete', $admin->id)
        ->assertHasErrors();

    expect(User::find($admin->id))->not->toBeNull();
});

test('an admin can delete a different, non-last-super-admin user', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $editor = User::factory()->create();
    $editor->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)->call('delete', $editor->id);

    expect(User::find($editor->id))->toBeNull();
});

test('blocking the sole Super Administrador is blocked', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('toggleBlock', $admin->id)
        ->assertHasErrors();

    expect($admin->refresh()->isActive())->toBeTrue();
});

test('an Administrador has no permission to delete users at all', function () {
    $this->seed(AclSeeder::class);

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Administrador');

    $admin = User::factory()->create();
    $admin->assignRole('Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('delete', $superAdmin->id)
        ->assertForbidden();

    expect(User::find($superAdmin->id))->not->toBeNull();
});

test('clicking edit on a user loads their data into the form', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $target = User::factory()->create(['name' => 'Fernanda Costa']);
    $target->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('edit', $target->id)
        ->assertSee('Fernanda Costa');
});

test('an Administrador has no permission to block users at all', function () {
    $this->seed(AclSeeder::class);

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Administrador');

    $admin = User::factory()->create();
    $admin->assignRole('Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->call('toggleBlock', $superAdmin->id)
        ->assertForbidden();

    expect($superAdmin->refresh()->isActive())->toBeTrue();
});

test('search filters the user list by name or email', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    User::factory()->create(['name' => 'Fernanda Costa', 'email' => 'fernanda@defensoria.am.gov.br']);
    User::factory()->create(['name' => 'Marcos Lima', 'email' => 'marcos@defensoria.am.gov.br']);

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set('search', 'Fernanda')
        ->assertSee('Fernanda Costa')
        ->assertDontSee('Marcos Lima');
});

test('a search with no match shows the empty message', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set('search', 'ninguem-com-este-nome')
        ->assertSee('Nenhum usuário encontrado.');
});

test('the list shows the last access of each user as day/month/year and time', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    User::factory()->create(['last_login_at' => '2026-03-05 14:30:00']);

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)->assertSee('05/03/2026 14:30');
});

test('changing the role via the inline select updates the user role', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $editor = User::factory()->create();
    $editor->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$editor->id}", 'Administrador')
        ->call('changeRole', $editor->id)
        ->assertHasNoErrors();

    expect($editor->refresh()->hasRole('Administrador'))->toBeTrue();
});

test('a user can be assigned to a custom role created in Papéis & Permissões', function () {
    $this->seed(AclSeeder::class);
    Role::create(['name' => 'Editor de Conteúdo', 'guard_name' => 'web']);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $target = User::factory()->create();
    $target->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$target->id}", 'Editor de Conteúdo')
        ->call('changeRole', $target->id)
        ->assertHasNoErrors();

    expect($target->refresh()->hasRole('Editor de Conteúdo'))->toBeTrue();
});

test('creating a user through the form can assign a custom role', function () {
    $this->seed(AclSeeder::class);
    Role::create(['name' => 'Editor de Conteúdo', 'guard_name' => 'web']);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $this->actingAs($admin);

    Livewire::test(UserForm::class)
        ->set('name', 'Novo Editor')
        ->set('username', 'novoeditor')
        ->set('email', 'novoeditor@defensoria.am.gov.br')
        ->set('password', 'password123')
        ->set('role', 'Editor de Conteúdo')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'novoeditor@defensoria.am.gov.br')->first();
    expect($user)->not->toBeNull()
        ->and($user->hasRole('Editor de Conteúdo'))->toBeTrue();
});

test('changing the role to Defensor via the inline select updates the user role', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $target = User::factory()->create();
    $target->assignRole('Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$target->id}", 'Defensor')
        ->call('changeRole', $target->id)
        ->assertHasNoErrors();

    expect($target->refresh()->hasRole('Defensor'))->toBeTrue();
});

test('demoting the sole Super Administrador via the inline select is blocked', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    // Delete the default Super Administrador so only our target remains
    User::where('email', 'admin@defensoria.am.gov.br')->delete();

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set("roleChoice.{$admin->id}", 'Administrador')
        ->call('changeRole', $admin->id)
        ->assertHasErrors(['role']);

    expect($admin->refresh()->hasRole('Super Administrador'))->toBeTrue();
});

test('bulkDelete removes selected users but skips the acting admin and the sole Super Administrador', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $editor1 = User::factory()->create();
    $editor1->assignRole('Defensor');
    $editor2 = User::factory()->create();
    $editor2->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set('selected', [$admin->id, $editor1->id, $editor2->id])
        ->call('bulkDelete');

    expect(User::find($admin->id))->not->toBeNull()
        ->and(User::find($editor1->id))->toBeNull()
        ->and(User::find($editor2->id))->toBeNull();
});

test('bulkBlock blocks selected users but skips the acting admin and the sole Super Administrador', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $editor = User::factory()->create();
    $editor->assignRole('Defensor');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)
        ->set('selected', [$admin->id, $editor->id])
        ->call('bulkBlock');

    expect($admin->refresh()->isActive())->toBeTrue()
        ->and($editor->refresh()->isActive())->toBeFalse();
});

test('bulkUnblock unblocks only the selected blocked users', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $this->actingAs($admin);

    $blocked = User::factory()->create();
    $blocked->assignRole('Defensor');
    Livewire::test(UserIndex::class)->call('toggleBlock', $blocked->id);
    expect($blocked->refresh()->isActive())->toBeFalse();

    Livewire::test(UserIndex::class)
        ->set('selected', [$blocked->id])
        ->call('bulkUnblock');

    expect($blocked->refresh()->isActive())->toBeTrue();
});

test('an Administrador has no permission to bulk block or bulk delete users', function () {
    $this->seed(AclSeeder::class);

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Administrador');
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');

    $this->actingAs($admin);

    Livewire::test(UserIndex::class)->set('selected', [$superAdmin->id])->call('bulkBlock')->assertForbidden();
    Livewire::test(UserIndex::class)->set('selected', [$superAdmin->id])->call('bulkDelete')->assertForbidden();

    expect(User::find($superAdmin->id))->not->toBeNull()
        ->and($superAdmin->refresh()->isActive())->toBeTrue();
});

test('an Administrador cannot create or update a user via UserForm, even by setting role to Super Administrador', function () {
    $this->seed(AclSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $this->actingAs($admin);

    Livewire::test(UserForm::class)
        ->set('name', 'Invasor')
        ->set('username', 'invasor')
        ->set('email', 'invasor@example.com')
        ->set('password', 'password123')
        ->set('role', 'Super Administrador')
        ->call('save')
        ->assertForbidden();

    expect(User::where('email', 'invasor@example.com')->exists())->toBeFalse();
});

test('toggleSelectAllOnPage selects then deselects every user on the current page', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $this->actingAs($admin);
    User::factory()->count(2)->create();

    $component = Livewire::test(UserIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(User::count());

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('forbids opening the edit form for a user who only has users.view', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('users.view');
    $this->actingAs($viewer);
    $target = User::factory()->create();

    Livewire::test(UserIndex::class)->call('edit', $target->id)->assertForbidden();
});

test('does not let the browser load a user into the form by writing editingUserId directly', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('users.view');
    $this->actingAs($viewer);
    $target = User::factory()->create();

    expect(fn () => Livewire::test(UserIndex::class)->set('editingUserId', $target->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('shows each row and bulk action only to users who hold its permission', function (array $permissions, array $visible, array $hidden) {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo($permissions);
    $this->actingAs($viewer);
    $target = User::factory()->create();

    Livewire::test(UserIndex::class)
        ->set('selected', [$target->id])
        ->assertSeeHtml($visible)
        ->assertDontSeeHtml($hidden);
})->with([
    'users.view only' => [
        ['users.view'],
        [],
        ['wire:click="edit(', 'wire:change="changeRole(', 'toggleBlock(', '$wire.delete(', 'wire:model.live="selected"', 'wire:click="bulkBlock"', 'wire:click="bulkUnblock"', '$wire.bulkDelete('],
    ],
    'users.update' => [
        ['users.view', 'users.update'],
        ['wire:click="edit(', 'wire:change="changeRole(', 'toggleBlock(', 'wire:model.live="selected"', 'wire:click="bulkBlock"', 'wire:click="bulkUnblock"'],
        ['$wire.delete(', '$wire.bulkDelete('],
    ],
    'users.delete' => [
        ['users.view', 'users.delete'],
        ['$wire.delete(', 'wire:model.live="selected"', '$wire.bulkDelete('],
        ['wire:click="edit(', 'wire:change="changeRole(', 'toggleBlock(', 'wire:click="bulkBlock"', 'wire:click="bulkUnblock"'],
    ],
]);

test('goes back to the last page after deleting the only user on it', function () {
    actingAsRole('Super Administrador');
    $users = collect(range(1, 11))->map(fn (int $number): User => User::factory()->create(['name' => sprintf('Paginacao %02d', $number)]));

    Livewire::test(UserIndex::class)
        ->set('search', 'Paginacao')
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Paginacao 11')
        ->call('delete', $users->last()->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Paginacao 10')
        ->assertDontSee('Paginacao 11');

    $this->assertSoftDeleted($users->last());
});

test('the list loads the roles of every user with a fixed number of queries', function () {
    actingAsRole('Super Administrador');
    User::factory()->count(2)->create()->each->assignRole('Defensor');

    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(UserIndex::class);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $countQueries();
    $withFewUsers = $countQueries();
    User::factory()->count(6)->create()->each->assignRole('Defensor');
    $withManyUsers = $countQueries();

    expect($withManyUsers)->toBe($withFewUsers);
});

test('a blocked person, such as a new one waiting for release from the institutional login, is marked in the list', function () {
    actingAsRole('Super Administrador');
    User::factory()->create(['name' => 'Pessoa Ativa']);
    User::factory()->create(['name' => 'Pessoa Aguardando', 'status' => UserStatus::Blocked]);

    $html = Livewire::test(UserIndex::class)->assertSeeInOrder(['Pessoa Aguardando', 'Bloqueado'])->html();

    expect(substr_count($html, 'Bloqueado'))->toBe(1);
});
