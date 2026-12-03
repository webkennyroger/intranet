<?php

use App\Enums\UserStatus;
use App\Http\Controllers\Auth\KeycloakController;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Keycloak\Provider as KeycloakProvider;

/**
 * Cria um usuário ativo já vinculado ao Keycloak (o "sub" padrão de
 * fakeKeycloakIdentity()) e, se pedido, com um papel do sistema.
 */
function ssoUser(?string $role = null, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'email' => 'ana.souza@defensoria.test',
        'status' => UserStatus::Active,
    ], $attributes));

    $user->forceFill(['keycloak_id' => 'kc-sub-1'])->save();

    if ($role !== null) {
        test()->seed(AclSeeder::class);
        $user->assignRole($role);
    }

    return $user;
}

test('the institutional login button sends the person to the Keycloak realm with the client of the intranet', function () {
    configureKeycloak();

    $response = $this->get(route('sso.redirect'));

    $response->assertRedirectContains('https://sso.example.test/realms/dpe/protocol/openid-connect/auth');

    expect($response->headers->get('Location'))
        ->toContain('client_id=intranet')
        ->toContain('response_type=code')
        ->toContain(rawurlencode('http://localhost/auth/keycloak/callback'));
});

test('without the Keycloak client configured the button goes back to the login with an explanation instead of an error page', function () {
    config()->set('services.keycloak', ['client_id' => null, 'client_secret' => null, 'redirect' => null, 'base_url' => null, 'realms' => null]);
    Socialite::shouldReceive('driver')->never();

    $this->get(route('sso.redirect'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'O login institucional ainda não está configurado neste ambiente. Procure o suporte de TI.');
});

test('without the Keycloak client configured the callback goes back to the login with an explanation', function () {
    config()->set('services.keycloak.client_secret', null);
    Socialite::shouldReceive('driver')->never();

    $this->get(route('sso.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'O login institucional ainda não está configurado neste ambiente. Procure o suporte de TI.');

    $this->assertGuest();
});

test('an active person known by the Keycloak id logs in and lands on the admin dashboard when they can use the admin area', function () {
    $user = ssoUser('Administrador', ['last_login_at' => null]);
    fakeKeycloakIdentity();

    $this->get(route('sso.callback'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->last_login_at)->not->toBeNull();
});

test('an active person without admin access lands on the site instead of a forbidden dashboard', function () {
    $user = ssoUser();
    fakeKeycloakIdentity();

    $this->get(route('sso.callback'))->assertRedirect(route('inicio'));

    $this->assertAuthenticatedAs($user);
});

test('the person returns to the page they were trying to open before the login', function () {
    ssoUser('Administrador');
    fakeKeycloakIdentity();

    $this->withSession(['url.intended' => route('admin.articles.index')])
        ->get(route('sso.callback'))
        ->assertRedirect(route('admin.articles.index'));
});

test('the session remembers it came from the institutional login and keeps the id token for the federated logout', function () {
    ssoUser('Administrador');
    fakeKeycloakIdentity(tokenBody: ['id_token' => 'meu-id-token']);

    $this->get(route('sso.callback'))
        ->assertSessionHas(KeycloakController::SSO_SESSION_KEY, true)
        ->assertSessionHas(KeycloakController::ID_TOKEN_SESSION_KEY, 'meu-id-token');
});

test('the institutional login does not issue a remember-me cookie, so the session ends with the Keycloak-validated one', function () {
    ssoUser('Administrador');
    fakeKeycloakIdentity();

    $response = $this->get(route('sso.callback'));

    $response->assertRedirect(route('dashboard'));
    expect(collect($response->headers->getCookies())->map->getName()->filter(fn (string $name) => str_starts_with($name, 'remember_web_')))->toBeEmpty();
});

test('a person who already has a local account is linked by e-mail, keeping their roles', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create(['email' => 'Ana.Souza@Defensoria.Test', 'status' => UserStatus::Active]);
    $user->assignRole('Administrador');
    fakeKeycloakIdentity(['id' => 'kc-novo-vinculo']);

    $this->get(route('sso.callback'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->keycloak_id)->toBe('kc-novo-vinculo')
        ->and($user->hasRole('Administrador'))->toBeTrue()
        ->and(User::whereRaw('LOWER(email) = ?', ['ana.souza@defensoria.test'])->count())->toBe(1);
});

test('a brand new person is created blocked and without roles, then waits for an administrator', function () {
    $this->seed(AclSeeder::class);
    fakeKeycloakIdentity();

    $this->get(route('sso.callback'))
        ->assertRedirect(route('sso.pending'))
        ->assertSessionHas('sso_pending_name', 'Ana Souza');

    $this->assertGuest();

    $user = User::where('email', 'ana.souza@defensoria.test')->firstOrFail();

    expect($user->status)->toBe(UserStatus::Blocked)
        ->and($user->keycloak_id)->toBe('kc-sub-1')
        ->and($user->roles)->toBeEmpty()
        ->and($user->last_login_at)->toBeNull();
});

test('an administrator releasing the new account is enough for the next login to work', function () {
    $this->seed(AclSeeder::class);
    fakeKeycloakIdentity();

    $this->get(route('sso.callback'))->assertRedirect(route('sso.pending'));

    $user = User::where('keycloak_id', 'kc-sub-1')->firstOrFail();
    $user->forceFill(['status' => UserStatus::Active])->save();
    $user->assignRole('Administrador');

    $this->get(route('sso.callback'))->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a blocked person is sent to the pending page and never logged in', function () {
    ssoUser('Administrador', ['status' => UserStatus::Blocked]);
    fakeKeycloakIdentity();

    $this->get(route('sso.callback'))
        ->assertRedirect(route('sso.pending'))
        ->assertSessionHas('sso_pending_name', 'Ana Souza');

    $this->assertGuest();
});

test('cancelling on the Keycloak screen goes back to the login without contacting the provider', function () {
    configureKeycloak();
    Socialite::shouldReceive('driver')->never();

    $this->get(route('sso.callback', ['error' => 'access_denied']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'Login institucional cancelado.');

    $this->assertGuest();
});

test('a failure talking to Keycloak shows a safe message and keeps the detail only in the log', function () {
    configureKeycloak();
    Log::spy();

    $provider = Mockery::mock(KeycloakProvider::class);
    $provider->shouldReceive('user')->andThrow(new RuntimeException('token=SEGREDO-NAO-PODE-APARECER'));
    Socialite::shouldReceive('driver')->with('keycloak')->andReturn($provider);

    $this->get(route('sso.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'Não foi possível concluir o login institucional. Tente novamente.');

    expect(json_encode(session()->all()))->not->toContain('SEGREDO-NAO-PODE-APARECER');
    Log::shouldHaveReceived('error')->once();
    $this->assertGuest();
});

test('an identity without e-mail is refused with an explanation and no account is created', function () {
    fakeKeycloakIdentity(['email' => '']);

    $this->get(route('sso.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'Sua conta institucional não possui e-mail cadastrado. Procure o suporte de TI.');

    expect(User::count())->toBe(0);
    $this->assertGuest();
});

test('an e-mail that belongs to an account already linked to another identity is refused', function () {
    $owner = ssoUser('Administrador');
    fakeKeycloakIdentity(['id' => 'kc-outra-pessoa']);

    $this->get(route('sso.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('login_error', 'Esta conta já está vinculada a outra identidade institucional. Procure o suporte de TI.');

    expect($owner->refresh()->keycloak_id)->toBe('kc-sub-1');
    $this->assertGuest();
});

test('the login errors of the institutional flow are shown on the login page', function () {
    $this->withSession(['login_error' => 'Login institucional cancelado.'])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('Login institucional cancelado.')
        ->assertSee('role="alert"', false);
});

test('a logged-in person cannot start the institutional login again', function (string $routeName) {
    actingAsRole('Administrador');

    $this->get(route($routeName))->assertRedirect(route('dashboard'));
})->with([
    'redirect' => 'sso.redirect',
    'callback' => 'sso.callback',
    'pending page' => 'sso.pending',
]);
