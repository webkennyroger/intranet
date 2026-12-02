<?php

use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

/**
 * Hash da senha gravada no admin padrão criado pelo AclSeeder.
 */
function defaultAdminPasswordHash(): string
{
    return User::withoutGlobalScopes()->where('email', 'admin@defensoria.am.gov.br')->value('password');
}

/**
 * Roda o AclSeeder pelo comando db:seed (como no deploy) e devolve a saída
 * do console, onde a senha gerada é exibida.
 */
function seedAclFromConsole(): string
{
    Artisan::call('db:seed', ['--class' => AclSeeder::class, '--force' => true]);

    return Artisan::output();
}

afterEach(function () {
    putenv('ADMIN_DEFAULT_PASSWORD');
});

test('the default admin password is "password" in the testing environment', function () {
    $this->seed(AclSeeder::class);

    expect(Hash::check('password', defaultAdminPasswordHash()))->toBeTrue();
});

test('outside local and testing the admin password comes from ADMIN_DEFAULT_PASSWORD', function () {
    app()->detectEnvironment(fn () => 'production');
    putenv('ADMIN_DEFAULT_PASSWORD=senha-definida-no-ambiente');

    seedAclFromConsole();

    expect(Hash::check('senha-definida-no-ambiente', defaultAdminPasswordHash()))->toBeTrue();
});

test('without ADMIN_DEFAULT_PASSWORD outside local a random password is generated and printed once', function () {
    app()->detectEnvironment(fn () => 'production');

    $output = seedAclFromConsole();

    preg_match('/não será exibida de novo\): (\S+)/u', $output, $matches);
    $printedPassword = $matches[1] ?? '';

    expect($printedPassword)->toHaveLength(24)
        ->and(Hash::check($printedPassword, defaultAdminPasswordHash()))->toBeTrue();
});

test('running the seeder again outside local prints no new password', function () {
    app()->detectEnvironment(fn () => 'production');
    seedAclFromConsole();
    $hashAfterFirstRun = defaultAdminPasswordHash();

    $output = seedAclFromConsole();

    expect($output)->not->toContain('Senha gerada')
        ->and(defaultAdminPasswordHash())->toBe($hashAfterFirstRun);
});

test('running the seeder again keeps a password the admin has already changed', function () {
    $this->seed(AclSeeder::class);
    User::where('email', 'admin@defensoria.am.gov.br')->first()
        ->forceFill(['password' => 'senha-trocada-pelo-admin'])
        ->save();

    $this->seed(AclSeeder::class);

    expect(Hash::check('senha-trocada-pelo-admin', defaultAdminPasswordHash()))->toBeTrue();
});
