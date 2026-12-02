<?php

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\PermissionManager;
use Spatie\Permission\Models\Role;

test('a user with status active isActive returns true', function () {
    $user = User::factory()->create(['status' => UserStatus::Active]);

    expect($user->isActive())->toBeTrue();
});

test('a user with status blocked isActive returns false', function () {
    $user = User::factory()->create(['status' => UserStatus::Blocked]);

    expect($user->isActive())->toBeFalse();
});

test('isSuperAdmin is true only for users holding the Super Administrador role', function () {
    Role::create(['name' => 'Super Administrador']);

    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');

    $editor = User::factory()->create();

    expect($admin->isSuperAdmin())->toBeTrue()
        ->and($editor->isSuperAdmin())->toBeFalse();
});

test('superAdministratorCount reflects how many users hold the role', function () {
    Role::create(['name' => 'Super Administrador']);

    expect(User::superAdministratorCount())->toBe(0);

    User::factory()->create()->assignRole('Super Administrador');

    expect(User::superAdministratorCount())->toBe(1);
});

test('canBeManagedBy lets only a Super Administrador manage the account of another Super Administrador', function () {
    Role::create(['name' => PermissionManager::SUPER_ADMIN_ROLE]);
    Role::create(['name' => 'Defensor']);

    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $otherSuperAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $defensor = User::factory()->create()->assignRole('Defensor');

    expect($otherSuperAdmin->canBeManagedBy($superAdmin))->toBeTrue()
        ->and($defensor->canBeManagedBy($superAdmin))->toBeTrue()
        ->and($defensor->canBeManagedBy($defensor))->toBeTrue()
        ->and($superAdmin->canBeManagedBy($defensor))->toBeFalse();
});

test('assignableRoles offers the Super Administrador role only to a Super Administrador', function () {
    Role::create(['name' => PermissionManager::SUPER_ADMIN_ROLE]);
    Role::create(['name' => 'Defensor']);

    $superAdmin = User::factory()->create()->assignRole(PermissionManager::SUPER_ADMIN_ROLE);
    $defensor = User::factory()->create()->assignRole('Defensor');

    expect($superAdmin->assignableRoles()->pluck('name')->all())->toBe(['Defensor', PermissionManager::SUPER_ADMIN_ROLE])
        ->and($defensor->assignableRoles()->pluck('name')->all())->toBe(['Defensor']);
});
