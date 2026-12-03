{{--
    Base das páginas de erro (403, 404, 419, 500 e 503): um cartão centralizado
    em pt-BR, no mesmo visual da tela de login. Fica de propósito independente
    de sessão, de usuário logado, de banco de dados e de Livewire (nada do
    layout do site, que lê a Aparência do banco), porque a página precisa abrir
    mesmo quando o erro vem justamente de uma dessas partes. Cada página só
    informa o código, o título, a mensagem e, se quiser, o botão de saída.
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — Intranet DPEMT</title>
    <x-layout.theme-init />
    {{-- Cores do modo escuro (as mesmas escadas neutras de SiteSetting::dark*BgFor()), fixas aqui porque esta página não lê a Aparência do banco. --}}
    <style>
        html.dark {
            --bg-base: #0e0e11;
            --bg-surface: #18181b;
            --bg-elevated: #27272a;
            --bg-hover: #3f3f46;
            --bg-card: #18181b;
            --border-color: #27272a;
        }
    </style>
    @vite(['resources/css/app.css'])
</head>
<body class="antialiased">
    <main class="min-h-screen flex items-center justify-center px-4 py-16" style="background-color: var(--bg-base);">
        <div class="w-full max-w-md text-center">
            <p class="text-sm font-semibold mb-6" style="color: var(--text-secondary);">Intranet DPEMT</p>

            <div class="rounded-3xl p-8 shadow-2xl" style="background-color: var(--bg-card); border: 1px solid var(--border-color);">
                <p class="text-6xl font-black" style="color: var(--brand-primary, #0C4A34);">@yield('code')</p>
                <h1 class="mt-3 text-2xl font-bold" style="color: var(--text-primary);">@yield('title')</h1>
                <p class="mt-2 text-sm" style="color: var(--text-secondary);">@yield('message')</p>

                @hasSection('action')
                    <div class="mt-6">
                        @yield('action')
                    </div>
                @endif
            </div>
        </div>
    </main>
</body>
</html>
