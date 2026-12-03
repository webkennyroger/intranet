<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\SsoAuthenticationException;
use App\Http\Controllers\Controller;
use App\Services\KeycloakUserResolver;
use App\Services\PermissionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Keycloak\Provider as KeycloakProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Login institucional (SSO) pelo Keycloak: leva a pessoa ao Keycloak, recebe o
 * retorno, encontra ou cria o usuário local (KeycloakUserResolver) e encerra a
 * sessão nos dois lados no logout. As falhas voltam para a tela de login, sob a
 * chave de erro "login", com mensagens seguras para exibir.
 */
class KeycloakController extends Controller
{
    /**
     * Chave de sessão com o id_token, exigido pelo Keycloak v18+ para que o
     * logout federado redirecione de volta para o sistema.
     */
    public const ID_TOKEN_SESSION_KEY = 'keycloak_id_token';

    /**
     * Marca a sessão aberta pelo login institucional (o id_token pode vir nulo),
     * para o logout saber que precisa encerrar também a sessão no Keycloak.
     */
    public const SSO_SESSION_KEY = 'keycloak_sso_session';

    public function redirect(): SymfonyRedirectResponse
    {
        if (! $this->isConfigured()) {
            return $this->backToLogin(SsoAuthenticationException::notConfigured()->getMessage());
        }

        return $this->driver()->redirect();
    }

    public function callback(Request $request, KeycloakUserResolver $resolveUser): RedirectResponse
    {
        // A pessoa pode cancelar na tela do Keycloak; nesse caso ele volta com erro.
        if ($request->has('error')) {
            return $this->backToLogin('Login institucional cancelado.');
        }

        if (! $this->isConfigured()) {
            return $this->backToLogin(SsoAuthenticationException::notConfigured()->getMessage());
        }

        try {
            $ssoUser = $this->driver()->user();
        } catch (Throwable $e) {
            // A mensagem original pode conter o token: só vai para o log, nunca para a tela.
            Log::error('Falha no callback do Keycloak', ['exception' => $e]);

            return $this->backToLogin(SsoAuthenticationException::providerFailure()->getMessage());
        }

        try {
            $user = $resolveUser->resolve($ssoUser);
        } catch (SsoAuthenticationException $e) {
            return $this->backToLogin($e->getMessage());
        }

        // Existe, mas ainda sem liberação (conta nova ou bloqueada): precisa de um administrador.
        if (! $user->isActive()) {
            return Redirect::route('sso.pending')->with('sso_pending_name', $user->name);
        }

        // Sem "lembrar de mim": o cookie remember reabriria a sessão sem consultar o Keycloak, e
        // quem fosse desligado lá continuaria entrando. Quando a sessão expira, o botão do login
        // institucional entra de volta sozinho enquanto a pessoa ainda estiver ativa no Keycloak.
        Auth::login($user, remember: false);
        $request->session()->regenerate();

        $request->session()->put(self::SSO_SESSION_KEY, true);
        $request->session()->put(self::ID_TOKEN_SESSION_KEY, $ssoUser->accessTokenResponseBody['id_token'] ?? null);

        $user->forceFill(['last_login_at' => now()])->save();

        // Quem não tem acesso ao painel vai para o site, em vez de cair num 403 do /dashboard.
        $destination = PermissionManager::canAccessAdmin($user) ? 'dashboard' : 'inicio';

        return Redirect::intended(route($destination));
    }

    /**
     * Encerra a sessão local e a do Keycloak (logout federado). Sem isso, o próximo
     * login entraria direto, sem pedir credenciais.
     */
    public function logout(Request $request): RedirectResponse
    {
        $idToken = $request->session()->get(self::ID_TOKEN_SESSION_KEY);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (! $this->isConfigured()) {
            return Redirect::route('login');
        }

        $logoutUrl = $this->driver()->getLogoutUrl(
            redirectUri: config('services.keycloak.logout_redirect') ?: config('app.url'),
            clientId: config('services.keycloak.client_id'),
            idTokenHint: $idToken,
        );

        return Redirect::away($logoutUrl);
    }

    /**
     * O contrato do Socialite não expõe os métodos próprios do Keycloak
     * (getLogoutUrl, entre outros), então resolvemos o driver concreto.
     */
    private function driver(): KeycloakProvider
    {
        $driver = Socialite::driver('keycloak');

        if (! $driver instanceof KeycloakProvider) {
            throw SsoAuthenticationException::providerFailure();
        }

        return $driver;
    }

    /**
     * O login institucional só funciona com o client do Keycloak cadastrado: sem
     * as cinco chaves, o Socialite estouraria um erro 500 no clique do botão.
     */
    private function isConfigured(): bool
    {
        return collect(['base_url', 'realms', 'client_id', 'client_secret', 'redirect'])
            ->every(fn (string $key): bool => filled(config("services.keycloak.{$key}")));
    }

    private function backToLogin(string $message): RedirectResponse
    {
        return Redirect::route('login')->with('login_error', $message);
    }
}
