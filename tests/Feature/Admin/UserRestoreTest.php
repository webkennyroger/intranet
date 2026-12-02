<?php

use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

test('lists deleted users only when "Mostrar excluídos" is on', function () {
    actingAsRole('Super Administrador');
    User::factory()->create(['name' => 'Ana Ativa']);
    User::factory()->create(['name' => 'Davi Removido'])->delete();

    Livewire::test(UserIndex::class)
        ->assertSee('Ana Ativa')
        ->assertDontSee('Davi Removido')
        ->set('showTrashed', true)
        ->assertSee('Davi Removido')
        ->assertDontSee('Ana Ativa');
});

test('tells that nobody was deleted when "Mostrar excluídos" is on and there are no deleted users', function () {
    actingAsRole('Super Administrador');

    Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->assertSee('Nenhum usuário excluído.');
});

test('clears the selection when switching between active and deleted users', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create();

    Livewire::test(UserIndex::class)
        ->set('selected', [$target->id])
        ->set('showTrashed', true)
        ->assertSet('selected', []);
});

test('restores a deleted user keeping their role and records it in the activity log', function () {
    $admin = actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['name' => 'Davi Removido']);
    $deleted->assignRole('Defensor');
    $deleted->delete();

    Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $deleted->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Usuário', message: 'Usuário Davi Removido restaurado com sucesso.', variant: 'success');

    $this->assertNotSoftDeleted($deleted);
    expect($deleted->refresh()->hasRole('Defensor'))->toBeTrue();
    $this->assertDatabaseHas('activity_logs', [
        'action' => 'activated',
        'description' => 'Usuário "Davi Removido" restaurado(a)',
        'subject_type' => User::class,
        'subject_id' => $deleted->id,
        'user_id' => $admin->id,
    ]);
});

test('refuses to restore a user whose email or username now belongs to an active user', function (string $field) {
    actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['name' => 'Davi Removido']);
    $deleted->delete();
    User::factory()->create([$field => $deleted->{$field}]);

    $index = Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $deleted->id)
        ->assertHasErrors(['restore']);

    expect($index->errors()->first('restore'))
        ->toContain('Não é possível restaurar Davi Removido')
        ->toContain('já pertence a outro usuário ativo');
    $this->assertSoftDeleted($deleted);
})->with(['email', 'username']);

test('forbids restoring a user without users.update, even with users.delete', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('users.view', 'users.delete');
    $this->actingAs($manager);
    $deleted = User::factory()->create();
    $deleted->delete();

    Livewire::test(UserIndex::class)->call('restore', $deleted->id)->assertForbidden();

    $this->assertSoftDeleted($deleted);
});

test('returns 404 when asked to restore a user who is not deleted', function () {
    actingAsRole('Super Administrador');
    $active = User::factory()->create();

    Livewire::test(UserIndex::class)->call('restore', $active->id)->assertNotFound();

    $this->assertDatabaseMissing('activity_logs', ['action' => 'activated', 'subject_id' => $active->id]);
});

test('shows the restore action for deleted users to a user with users.update', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('users.view', 'users.update');
    $this->actingAs($manager);
    User::factory()->create()->delete();

    Livewire::test(UserIndex::class)->set('showTrashed', true)->assertSee('Restaurar');
});

test('hides the restore action from a user without users.update', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('users.view', 'users.delete');
    $this->actingAs($viewer);
    User::factory()->create()->delete();

    Livewire::test(UserIndex::class)->set('showTrashed', true)->assertDontSee('Restaurar');
});

test('goes back to the last page of the deleted users after restoring the only one on it', function () {
    actingAsRole('Super Administrador');
    $deleted = collect(range(1, 11))->map(function (int $number): User {
        $user = User::factory()->create(['name' => sprintf('Excluida %02d', $number)]);
        $user->delete();

        return $user;
    });

    Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->set('search', 'Excluida')
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Excluida 11')
        ->call('restore', $deleted->last()->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Excluida 10')
        ->assertDontSee('Excluida 11');
});
