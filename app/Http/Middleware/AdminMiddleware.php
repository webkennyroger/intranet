<?php

namespace App\Http\Middleware;

use App\Services\PermissionManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe o acesso ao painel administrativo a usuários autenticados que
 * tenham acesso liberado (PermissionManager::canAccessAdmin): o Super
 * Administrador ou quem possui ao menos uma permissão de visualização de
 * módulo, seja de um papel padrão ou de um papel personalizado.
 */
class AdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        if (! PermissionManager::canAccessAdmin($request->user())) {
            abort(403, 'Acesso ao painel administrativo negado.');
        }

        return $next($request);
    }
}
