<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PermissionMiddleware;
use App\Services\PermissionManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Atrás de proxy/load balancer com HTTPS (Docker em produção), o Laravel
        // só confia nos cabeçalhos X-Forwarded-* dos IPs/CIDRs listados em
        // TRUSTED_PROXIES (separados por vírgula). "*" confia em qualquer origem
        // e só é aceitável se o container não estiver exposto direto: quem
        // forja o X-Forwarded-For burla o limite de tentativas do login. Sem a
        // variável, nada muda no ambiente local.
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)));
        }

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);

        // Quem já está logado e abre /login volta para a página certa: o painel
        // só para quem tem acesso a ele (senão cairia num 403) e o site para os demais.
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            return $user && PermissionManager::canAccessAdmin($user)
                ? route('dashboard')
                : route('inicio');
        });

        // Derruba a sessão de quem foi bloqueado depois de logar. Fica no grupo
        // "web" para valer também em /livewire/update, não só nas páginas.
        $middleware->web(append: [EnsureUserIsActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Esta regra SUBSTITUI a padrão do Laravel (expectsJson()), então ela
        // precisa mantê-la: sem isso um upload recusado em /livewire/upload-file
        // (arquivo grande demais, tipo inválido) virava um redirecionamento 302
        // em vez do 422 em JSON que o JS do Livewire sabe ler, e o upload ficava
        // travado sem mensagem de erro.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Token CSRF/sessão expirada em requisição web comum: volta ao login com
        // um aviso em vez de mostrar a página 419. O Livewire (cabeçalho
        // X-Livewire) e as requisições JSON têm tratamento próprio e seguem com
        // o 419 de sempre. O Laravel converte o TokenMismatchException em
        // HttpException 419 antes de chamar este callback.
        $exceptions->render(function (HttpException $e, Request $request): ?RedirectResponse {
            if ($e->getStatusCode() !== 419 || $request->hasHeader('X-Livewire') || $request->expectsJson()) {
                return null;
            }

            return redirect()->route('login')->with('status', 'Sua sessão expirou. Entre novamente.');
        });
    })->create();
