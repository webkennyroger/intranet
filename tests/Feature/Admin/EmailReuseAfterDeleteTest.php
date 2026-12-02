<?php

use App\Livewire\Admin\Users\UserForm;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

test('creates a user with the email and username of a deleted user', function () {
    actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['email' => 'maria@defensoria.am.gov.br', 'username' => 'maria.silva']);
    $deleted->delete();

    Livewire::test(UserForm::class)
        ->set('name', 'Maria Silva')
        ->set('username', 'maria.silva')
        ->set('email', 'maria@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', 'Defensor')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertSoftDeleted($deleted);
    $replacement = User::where('email', 'maria@defensoria.am.gov.br')->firstOrFail();
    expect($replacement->id)->not->toBe($deleted->id)
        ->and($replacement->username)->toBe('maria.silva');
});

test('rejects a new user whose email belongs to an active user', function () {
    actingAsRole('Super Administrador');
    User::factory()->create(['email' => 'carlos@defensoria.am.gov.br']);

    $form = Livewire::test(UserForm::class)
        ->set('name', 'Outro Carlos')
        ->set('username', 'outro.carlos')
        ->set('email', 'carlos@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', 'Defensor')
        ->call('save')
        ->assertHasErrors(['email' => 'unique']);

    expect($form->errors()->first('email'))->toContain('já está sendo utilizado');
    $this->assertDatabaseMissing('users', ['username' => 'outro.carlos']);
});

test('rejects a new user whose username belongs to an active user', function () {
    actingAsRole('Super Administrador');
    User::factory()->create(['username' => 'carlos.souza']);

    $form = Livewire::test(UserForm::class)
        ->set('name', 'Outro Carlos')
        ->set('username', 'carlos.souza')
        ->set('email', 'outro.carlos@defensoria.am.gov.br')
        ->set('password', 'senha-segura-123')
        ->set('role', 'Defensor')
        ->call('save')
        ->assertHasErrors(['username' => 'unique']);

    expect($form->errors()->first('username'))->toContain('já está sendo utilizado');
    $this->assertDatabaseMissing('users', ['email' => 'outro.carlos@defensoria.am.gov.br']);
});

test('the database rejects two active users with the same email or username but accepts them next to deleted ones', function () {
    $active = User::factory()->create(['email' => 'unico@defensoria.am.gov.br', 'username' => 'unico']);

    expect(fn () => User::factory()->create(['email' => $active->email]))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => User::factory()->create(['username' => $active->username]))->toThrow(UniqueConstraintViolationException::class);

    $active->delete();

    expect(User::factory()->create(['email' => 'unico@defensoria.am.gov.br', 'username' => 'unico'])->exists)->toBeTrue();
});
