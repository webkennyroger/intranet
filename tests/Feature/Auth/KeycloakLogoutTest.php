<?php

use App\Http\Controllers\Auth\KeycloakController;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Envia o logout como uma sessão aberta pelo login institucional, com o
 * id_token que o Keycloak entregou no login (ou sem ele, se $idToken for null).
 */
function logoutFromInstitutionalSession(User $user, ?string $idToken = 'meu-id-token'): TestResponse
{
    return test()->actingAs($user)
        ->withSession([
            KeycloakController::SSO_SESSION_KEY => true,
            KeycloakController::ID_TOKEN_SESSION_KEY => $idToken,
        ])
        ->post(route('logout'));
}

test('a session opened by the institutional login also ends in Keycloak, so the next login asks for credentials', function () {
    configureKeycloak();

    $response = logoutFromInstitutionalSession(User::factory()->create());

    $response->assertRedirectContains('https://sso.example.test/realms/dpe/protocol/openid-connect/logout');

    expect($response->headers->get('Location'))
        ->toContain('post_logout_redirect_uri='.urlencode('http://localhost'))
        ->toContain('client_id=intranet')
        ->toContain('id_token_hint=meu-id-token');

    $this->assertGuest();
    $response->assertSessionMissing(KeycloakController::SSO_SESSION_KEY)
        ->assertSessionMissing(KeycloakController::ID_TOKEN_SESSION_KEY);
});

test('without an id token the Keycloak logout still returns to the intranet through the client id', function () {
    configureKeycloak();

    $location = logoutFromInstitutionalSession(User::factory()->create(), idToken: null)->headers->get('Location');

    expect($location)
        ->toContain('client_id=intranet')
        ->not->toContain('id_token_hint');
});

test('the logout returns to the configured post-logout address, or to the app URL when none is set', function () {
    configureKeycloak();
    config()->set('services.keycloak.logout_redirect', 'https://intranet.example.test/');

    $location = logoutFromInstitutionalSession(User::factory()->create())->headers->get('Location');

    expect($location)->toContain('post_logout_redirect_uri='.urlencode('https://intranet.example.test/'));

    config()->set('services.keycloak.logout_redirect', null);
    config()->set('app.url', 'https://app.example.test');

    $location = logoutFromInstitutionalSession(User::factory()->create())->headers->get('Location');

    expect($location)->toContain('post_logout_redirect_uri='.urlencode('https://app.example.test'));
});

test('a session opened with the local password ends only in the intranet, even for an account linked to Keycloak', function () {
    configureKeycloak();
    $user = User::factory()->create();
    $user->forceFill(['keycloak_id' => 'kc-sub-1'])->save();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('an institutional session still ends locally when Keycloak is no longer configured', function () {
    config()->set('services.keycloak.base_url', null);

    logoutFromInstitutionalSession(User::factory()->create())
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
