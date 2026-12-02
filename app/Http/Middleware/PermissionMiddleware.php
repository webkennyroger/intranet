<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        foreach ($permissions as $permission) {
            // can() devolve false (403) quando a permissão ainda não existe no
            // banco — um módulo novo sem o AclSeeder rodado —, enquanto
            // hasPermissionTo() lançaria PermissionDoesNotExist (erro 500).
            if (! $request->user()->can($permission)) {
                abort(403, 'Permissão negada.');
            }
        }

        return $next($request);
    }
}
