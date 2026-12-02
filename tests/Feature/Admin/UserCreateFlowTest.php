<?php

use App\Livewire\Admin\Users\UserForm;
use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('a user with users.create saves a new user through the form and finds them in the list', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('users.view', 'users.create');
    $this->actingAs($manager);

    Livewire::test(UserForm::class)
        ->set('name', 'Marina Alves')
        ->set('username', 'marina.alves')
        ->set('email', 'marina@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', 'Defensor')
        ->set('department', 'Núcleo Cível')
        ->set('birthDate', '1990-05-17')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('user-saved');

    $created = User::where('email', 'marina@defensoria.am.gov.br')->firstOrFail();
    expect($created->name)->toBe('Marina Alves')
        ->and($created->username)->toBe('marina.alves')
        ->and($created->department)->toBe('Núcleo Cível')
        ->and($created->birth_date->toDateString())->toBe('1990-05-17')
        ->and($created->isActive())->toBeTrue()
        ->and($created->hasRole('Defensor'))->toBeTrue()
        ->and(Hash::check('senha-segura-123', $created->password))->toBeTrue();

    Livewire::test(UserIndex::class)
        ->assertSee('Marina Alves')
        ->assertSee('marina@defensoria.am.gov.br');
});

test('shows the new user button to a user with users.create', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('users.view', 'users.create');
    $this->actingAs($manager);

    Livewire::test(UserIndex::class)->assertSeeHtml('wire:click="closeForm"');
});

test('hides the new user button from a user without users.create', function () {
    $this->seed(AclSeeder::class);
    $editor = User::factory()->create();
    $editor->givePermissionTo('users.view', 'users.update');
    $this->actingAs($editor);

    Livewire::test(UserIndex::class)->assertDontSeeHtml('wire:click="closeForm"');
});

test('forbids saving a new user for a user without users.create, even with users.update', function () {
    $this->seed(AclSeeder::class);
    $editor = User::factory()->create();
    $editor->givePermissionTo('users.view', 'users.update');
    $this->actingAs($editor);

    Livewire::test(UserForm::class)
        ->set('name', 'Sem Permissão')
        ->set('username', 'sem.permissao')
        ->set('email', 'sem.permissao@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', 'Defensor')
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'sem.permissao@defensoria.am.gov.br']);
});

test('the new user button opens the form empty after a user was being edited', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('users.view', 'users.create', 'users.update');
    $this->actingAs($manager);
    $target = User::factory()->create();

    Livewire::test(UserIndex::class)
        ->call('edit', $target->id)
        ->assertSet('editingUserId', $target->id)
        ->assertSee('Editar usuário')
        ->call('closeForm')
        ->assertSet('editingUserId', null)
        ->assertDontSee('Editar usuário');
});
