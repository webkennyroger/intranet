<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\Users\UserIndex;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Grava uma sessão do driver "database" para o usuário, como o Laravel faz ao logá-lo.
 */
function insertDatabaseSessionFor(User $user): void
{
    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => '',
        'last_activity' => time(),
    ]);
}

test('blocking a user ends their database sessions and remember token at once', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create(['remember_token' => 'token-de-lembrar-me']);
    $bystander = User::factory()->create();
    insertDatabaseSessionFor($target);
    insertDatabaseSessionFor($bystander);

    Livewire::test(UserIndex::class)->call('toggleBlock', $target->id);

    expect($target->refresh()->isActive())->toBeFalse();
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('users', ['id' => $target->id, 'remember_token' => null]);
    $this->assertDatabaseHas('sessions', ['user_id' => $bystander->id]);
});

test('deleting a user ends their database sessions and remember token at once', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create(['remember_token' => 'token-de-lembrar-me']);
    $bystander = User::factory()->create();
    insertDatabaseSessionFor($target);
    insertDatabaseSessionFor($bystander);

    Livewire::test(UserIndex::class)->call('delete', $target->id);

    $this->assertSoftDeleted($target);
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('users', ['id' => $target->id, 'remember_token' => null]);
    $this->assertDatabaseHas('sessions', ['user_id' => $bystander->id]);
});

test('blocking users in bulk ends their database sessions and remember tokens at once', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create(['remember_token' => 'token-de-lembrar-me']);
    $bystander = User::factory()->create();
    insertDatabaseSessionFor($target);
    insertDatabaseSessionFor($bystander);

    Livewire::test(UserIndex::class)->set('selected', [$target->id])->call('bulkBlock');

    expect($target->refresh()->isActive())->toBeFalse();
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('users', ['id' => $target->id, 'remember_token' => null]);
    $this->assertDatabaseHas('sessions', ['user_id' => $bystander->id]);
});

test('deleting users in bulk ends their database sessions and remember tokens at once', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create(['remember_token' => 'token-de-lembrar-me']);
    $bystander = User::factory()->create();
    insertDatabaseSessionFor($target);
    insertDatabaseSessionFor($bystander);

    Livewire::test(UserIndex::class)->set('selected', [$target->id])->call('bulkDelete');

    $this->assertSoftDeleted($target);
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('users', ['id' => $target->id, 'remember_token' => null]);
    $this->assertDatabaseHas('sessions', ['user_id' => $bystander->id]);
});

test('unblocking a user leaves their sessions and remember token alone', function () {
    actingAsRole('Super Administrador');
    $target = User::factory()->create(['status' => UserStatus::Blocked, 'remember_token' => 'token-de-lembrar-me']);
    insertDatabaseSessionFor($target);

    Livewire::test(UserIndex::class)->call('toggleBlock', $target->id);

    expect($target->refresh()->isActive())->toBeTrue();
    $this->assertDatabaseHas('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('users', ['id' => $target->id, 'remember_token' => 'token-de-lembrar-me']);
});
