<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rede de segurança contra sessão de usuário bloqueado. O status só era
 * conferido no formulário de login, então quem fosse bloqueado depois de
 * logar seguia navegando (e disparando ações do Livewire) até a sessão
 * expirar. Registrado no grupo "web", este middleware roda em toda requisição,
 * inclusive em /livewire/update, e derruba a sessão de quem não está ativo,
 * qualquer que seja o driver de sessão.
 */
class EnsureUserIsActive
{
    public const BLOCKED_MESSAGE = 'Sua conta está bloqueada. Procure o administrador.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isActive()) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', self::BLOCKED_MESSAGE);
    }
}
