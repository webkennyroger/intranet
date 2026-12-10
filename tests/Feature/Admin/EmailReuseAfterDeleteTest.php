<?php

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

test('the database rejects two active users with the same email or username but accepts them next to deleted ones', function () {
    $active = User::factory()->create(['email' => 'unico@defensoria.am.gov.br', 'username' => 'unico']);

    expect(fn () => User::factory()->create(['email' => $active->email]))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => User::factory()->create(['username' => $active->username]))->toThrow(UniqueConstraintViolationException::class);

    $active->delete();

    expect(User::factory()->create(['email' => 'unico@defensoria.am.gov.br', 'username' => 'unico'])->exists)->toBeTrue();
});
