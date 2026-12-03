<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Logout. Invalida a sessão e gera um novo token CSRF; quem entrou pelo login
 * institucional encerra também a sessão no Keycloak (logout federado), senão o
 * próximo login voltaria direto, sem passar pela tela de credenciais.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request, KeycloakController $keycloak): RedirectResponse
    {
        if ($request->session()->get(KeycloakController::SSO_SESSION_KEY) === true) {
            return $keycloak->logout($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
