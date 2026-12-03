<?php

use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Livewire\Livewire;

/**
 * Restaurar um usuário excluído: o e-mail é comparado sem diferenciar
 * maiúsculas (o SSO grava em minúsculas) e um "keycloak_id" que já é de outra
 * conta ativa recusa a restauração, em vez de estourar o índice único parcial
 * (erro 500).
 */
test('refuses to restore a user whose email only differs in letter case from an active user', function () {
    actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['name' => 'Davi Removido', 'email' => 'Davi.Removido@Defensoria.MT.gov.br']);
    $deleted->delete();
    User::factory()->create(['email' => 'davi.removido@defensoria.mt.gov.br']);

    $index = Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $deleted->id)
        ->assertHasErrors(['restore']);

    expect($index->errors()->first('restore'))->toContain('já pertence a outro usuário ativo');
    $this->assertSoftDeleted($deleted);
});

test('refuses to restore a user whose Keycloak account already belongs to an active user instead of failing with a 500', function () {
    actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['name' => 'Davi Removido']);
    $deleted->forceFill(['keycloak_id' => 'sub-123'])->save();
    $deleted->delete();
    User::factory()->create()->forceFill(['keycloak_id' => 'sub-123'])->save();

    $index = Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $deleted->id)
        ->assertHasErrors(['restore']);

    expect($index->errors()->first('restore'))
        ->toContain('Não é possível restaurar Davi Removido')
        ->toContain('login institucional');
    $this->assertSoftDeleted($deleted);
});

test('restores a user with a Keycloak id when no active user shares it', function () {
    actingAsRole('Super Administrador');
    $deleted = User::factory()->create(['name' => 'Davi Removido']);
    $deleted->forceFill(['keycloak_id' => 'sub-123'])->save();
    $deleted->delete();
    User::factory()->create()->forceFill(['keycloak_id' => 'sub-999'])->save();

    Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $deleted->id)
        ->assertHasNoErrors();

    $this->assertNotSoftDeleted($deleted);
});

test('another deleted user with the same email does not block the restore', function () {
    actingAsRole('Super Administrador');
    $first = User::factory()->create(['email' => 'repetido@defensoria.mt.gov.br']);
    $first->delete();
    $second = User::factory()->create(['email' => 'REPETIDO@defensoria.mt.gov.br']);
    $second->delete();

    Livewire::test(UserIndex::class)
        ->set('showTrashed', true)
        ->call('restore', $first->id)
        ->assertHasNoErrors();

    $this->assertNotSoftDeleted($first);
});

test('listing the users fills the role select of each user on the page, and the computed list does not touch the state', function () {
    actingAsRole('Super Administrador');
    $defensor = User::factory()->create(['name' => 'Ana Defensora']);
    $defensor->assignRole('Defensor');

    $component = Livewire::test(UserIndex::class)
        ->assertSet("roleChoice.{$defensor->id}", 'Defensor');

    // Ler a lista (propriedade calculada) não pode gravar em roleChoice.
    $instance = $component->instance();
    $instance->roleChoice = [];
    unset($instance->users);
    $instance->users;

    expect($instance->roleChoice)->toBe([]);

    // Na tela seguinte (busca, página, "Mostrar excluídos") o select é preenchido de novo,
    // sem apagar uma escolha ainda não aplicada.
    $component->set('search', 'Ana')
        ->assertSet("roleChoice.{$defensor->id}", 'Defensor')
        ->set("roleChoice.{$defensor->id}", 'Administrador')
        ->set('search', '')
        ->assertSet("roleChoice.{$defensor->id}", 'Administrador');
});
