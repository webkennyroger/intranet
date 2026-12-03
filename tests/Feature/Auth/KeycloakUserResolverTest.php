<?php

use App\Enums\UserStatus;
use App\Exceptions\SsoAuthenticationException;
use App\Models\User;
use App\Services\KeycloakUserResolver;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SocialiteProviders\Manager\OAuth2\User as KeycloakIdentity;
use Spatie\Permission\Models\Role;

/**
 * Monta a identidade que o Keycloak devolveria no login (o "sub" vira o id).
 *
 * @param  array<string, string|null>  $attributes  id, nickname, name e email
 */
function keycloakIdentity(array $attributes = []): KeycloakIdentity
{
    return (new KeycloakIdentity)->map(array_merge([
        'id' => 'kc-sub-1',
        'nickname' => 'ana.souza',
        'name' => 'Ana Souza',
        'email' => 'ana.souza@defensoria.test',
    ], $attributes));
}

/**
 * Passa a identidade pelo resolvedor, como o callback do login institucional faz.
 *
 * @param  array<string, string|null>  $attributes
 */
function resolveKeycloakUser(array $attributes = []): User
{
    return app(KeycloakUserResolver::class)->resolve(keycloakIdentity($attributes));
}

test('a new identity becomes a blocked account without roles, linked to the Keycloak id', function () {
    $this->seed(AclSeeder::class);

    $user = resolveKeycloakUser();

    expect($user->exists)->toBeTrue()
        ->and($user->status)->toBe(UserStatus::Blocked)
        ->and($user->keycloak_id)->toBe('kc-sub-1')
        ->and($user->name)->toBe('Ana Souza')
        ->and($user->email)->toBe('ana.souza@defensoria.test')
        ->and($user->username)->toBe('ana.souza')
        ->and($user->roles)->toBeEmpty()
        ->and($user->getAllPermissions())->toBeEmpty()
        ->and($user->isSsoUser())->toBeTrue();
});

test('the account created for a new identity gets an unusable random password', function () {
    $first = resolveKeycloakUser();
    $second = resolveKeycloakUser(['id' => 'kc-sub-2', 'email' => 'bia@defensoria.test']);

    expect(Hash::isHashed($first->password))->toBeTrue()
        ->and($first->password)->not->toBe($second->password);
});

test('the e-mail is stored in lower case and the name falls back to the nickname and then to the e-mail', function (array $attributes, string $expectedName) {
    $user = resolveKeycloakUser(array_merge(['email' => 'Ana.Souza@Defensoria.Test'], $attributes));

    expect($user->email)->toBe('ana.souza@defensoria.test')
        ->and($user->name)->toBe($expectedName);
})->with([
    'with a name' => [['name' => 'Ana Souza'], 'Ana Souza'],
    'without a name' => [['name' => null, 'nickname' => 'ana.s'], 'ana.s'],
    'without name and nickname' => [['name' => null, 'nickname' => null], 'ana.souza@defensoria.test'],
]);

test('the username comes from the e-mail and gets a number when it is already taken', function () {
    $first = resolveKeycloakUser(['id' => 'kc-1', 'email' => 'ana.souza@um.test']);
    $second = resolveKeycloakUser(['id' => 'kc-2', 'email' => 'ana.souza@dois.test']);
    $third = resolveKeycloakUser(['id' => 'kc-3', 'email' => 'ana.souza@tres.test']);

    expect($first->username)->toBe('ana.souza')
        ->and($second->username)->toBe('ana.souza.2')
        ->and($third->username)->toBe('ana.souza.3');
});

test('an e-mail whose local part has no usable characters still gets a username', function () {
    expect(resolveKeycloakUser(['email' => '+++@defensoria.test'])->username)->toBe('usuario');
});

test('resolving the same identity again returns the same account', function () {
    $first = resolveKeycloakUser();
    $second = resolveKeycloakUser();

    expect($second->is($first))->toBeTrue()
        ->and(User::count())->toBe(1);
});

test('a person already linked is found by the Keycloak id even after the e-mail changed there', function () {
    $user = User::factory()->create(['email' => 'antigo@defensoria.test', 'name' => 'Nome Antigo']);
    $user->forceFill(['keycloak_id' => 'kc-sub-1'])->save();

    $resolved = resolveKeycloakUser(['email' => 'novo@defensoria.test', 'name' => 'Nome Novo']);

    expect($resolved->is($user))->toBeTrue()
        ->and($resolved->refresh()->email)->toBe('novo@defensoria.test')
        ->and($resolved->name)->toBe('Nome Novo')
        ->and(User::count())->toBe(1);
});

test('the e-mail is kept when another account already uses the one coming from Keycloak', function () {
    $user = User::factory()->create(['email' => 'ana@defensoria.test']);
    $user->forceFill(['keycloak_id' => 'kc-sub-1'])->save();
    User::factory()->create(['email' => 'bia@defensoria.test']);

    $resolved = resolveKeycloakUser(['email' => 'bia@defensoria.test', 'name' => 'Ana Atualizada']);

    expect($resolved->is($user))->toBeTrue()
        ->and($resolved->refresh()->email)->toBe('ana@defensoria.test')
        ->and($resolved->name)->toBe('Ana Atualizada');
});

test('an existing local account is linked by e-mail, ignoring case, and keeps its roles, status and username', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create([
        'email' => 'Ana.Souza@Defensoria.Test',
        'username' => 'ana.antiga',
        'status' => UserStatus::Blocked,
    ]);
    $user->assignRole('Defensor');

    $resolved = resolveKeycloakUser();

    expect($resolved->is($user))->toBeTrue()
        ->and($resolved->keycloak_id)->toBe('kc-sub-1')
        ->and($resolved->username)->toBe('ana.antiga')
        ->and($resolved->status)->toBe(UserStatus::Blocked)
        ->and($resolved->hasRole('Defensor'))->toBeTrue()
        ->and(User::whereRaw('LOWER(email) = ?', ['ana.souza@defensoria.test'])->count())->toBe(1);
});

test('an account with administrative power is not linked by e-mail unless Keycloak says the e-mail is verified', function (string $role, array $raw) {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create(['email' => 'ana.souza@defensoria.test']);
    $admin->assignRole($role);

    expect(fn () => resolveKeycloakUser(['user' => $raw]))
        ->toThrow(SsoAuthenticationException::class, 'O e-mail desta conta ainda não foi verificado');

    expect($admin->refresh()->keycloak_id)->toBeNull();
})->with([
    'super admin, flag false' => ['Super Administrador', ['email_verified' => false]],
    'super admin, flag absent' => ['Super Administrador', []],
]);

test('a custom role that manages users or roles counts as administrative power too', function (string $permission) {
    $this->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Gestor de pessoas', 'guard_name' => 'web']);
    $role->givePermissionTo($permission);
    $manager = User::factory()->create(['email' => 'ana.souza@defensoria.test']);
    $manager->assignRole($role);

    expect(fn () => resolveKeycloakUser(['user' => ['email_verified' => false]]))
        ->toThrow(SsoAuthenticationException::class);
})->with(['roles.manage', 'users.create', 'users.update', 'users.delete']);

test('an account with administrative power is linked by e-mail once Keycloak confirms the e-mail', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create(['email' => 'ana.souza@defensoria.test']);
    $admin->assignRole('Super Administrador');

    $resolved = resolveKeycloakUser(['user' => ['email_verified' => true]]);

    expect($resolved->is($admin))->toBeTrue()
        ->and($resolved->keycloak_id)->toBe('kc-sub-1');
});

test('a person without administrative power is still linked by e-mail when the verified flag is missing', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create(['email' => 'ana.souza@defensoria.test']);
    $user->assignRole('Defensor');

    expect(resolveKeycloakUser(['user' => ['email_verified' => false]])->is($user))->toBeTrue();
});

test('a local account already linked to another identity is never taken over', function () {
    $user = User::factory()->create(['email' => 'ana.souza@defensoria.test']);
    $user->forceFill(['keycloak_id' => 'kc-dono-da-conta'])->save();

    expect(fn () => resolveKeycloakUser(['id' => 'kc-outra-pessoa']))
        ->toThrow(SsoAuthenticationException::class, 'Esta conta já está vinculada a outra identidade institucional.');

    expect($user->refresh()->keycloak_id)->toBe('kc-dono-da-conta');
});

test('an identity without the Keycloak id is refused', function (?string $id) {
    expect(fn () => resolveKeycloakUser(['id' => $id]))
        ->toThrow(SsoAuthenticationException::class, 'Não foi possível concluir o login institucional.');

    expect(User::count())->toBe(0);
})->with([
    'empty' => [''],
    'blank' => ['   '],
    'missing' => [null],
]);

test('an identity without e-mail is refused', function (?string $email) {
    expect(fn () => resolveKeycloakUser(['email' => $email]))
        ->toThrow(SsoAuthenticationException::class, 'Sua conta institucional não possui e-mail cadastrado.');

    expect(User::count())->toBe(0);
})->with([
    'empty' => [''],
    'blank' => ['   '],
    'missing' => [null],
]);

test('a deleted account does not block the person from coming back: they get a fresh one', function () {
    $deleted = User::factory()->create(['email' => 'ana.souza@defensoria.test', 'username' => 'ana.souza']);
    $deleted->forceFill(['keycloak_id' => 'kc-sub-1'])->save();
    $deleted->delete();

    $user = resolveKeycloakUser();

    expect($user->is($deleted))->toBeFalse()
        ->and($user->status)->toBe(UserStatus::Blocked)
        ->and($user->keycloak_id)->toBe('kc-sub-1')
        ->and(User::withTrashed()->count())->toBe(2);
});

test('two simultaneous first logins of the same person end up in the same account', function () {
    $raced = false;

    // Outro pedido do mesmo primeiro login ganha a corrida: grava a conta bem
    // antes do insert do pedido atual, que então bate no índice único.
    User::creating(function () use (&$raced): void {
        if ($raced) {
            return;
        }

        $raced = true;

        DB::table('users')->insert([
            'name' => 'Ana Souza',
            'username' => 'ana.souza',
            'email' => 'ana.souza@defensoria.test',
            'password' => 'x',
            'status' => UserStatus::Blocked->value,
            'keycloak_id' => 'kc-sub-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $user = resolveKeycloakUser();

    expect($raced)->toBeTrue()
        ->and($user->keycloak_id)->toBe('kc-sub-1')
        ->and(User::count())->toBe(1);
});
