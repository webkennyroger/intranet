{{--
    Tela de login da Intranet, no mesmo desenho do login do ESDEP: um cartão
    central com o botão "Entrar com a conta institucional" (SSO pelo Keycloak).
    O formulário de e-mail e senha é o acesso do Super Administrador (a conta de
    emergência, para quando o Keycloak estiver fora do ar): fica recolhido sob o
    botão e só abre a pedido ou depois de uma tentativa de senha.
    O aviso vermelho do topo mostra os erros que não são de um campo — login
    institucional, credenciais inválidas, conta bloqueada, tentativas demais —,
    vindos do componente Livewire (chave "login") ou de um redirecionamento do
    SSO (flash "login_error"); o aviso amarelo ("status") vem dos
    redirecionamentos que encerram a sessão (conta bloqueada no meio da sessão,
    sessão expirada).
--}}
@php
    $loginError = session('login_error') ?? $errors->first('login');
@endphp
<div class="min-h-screen flex items-center justify-center px-4 py-16" style="background-color: var(--bg-base);">
    <div class="w-full max-w-md rounded-xl p-8 shadow-sm" style="background-color: var(--bg-card); border: 1px solid var(--border-color);">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold" style="color: var(--text-primary);">Intranet DPEMT</h1>
            <p class="text-sm mt-1" style="color: var(--text-secondary);">Defensoria Pública do Estado de Mato Grosso</p>
        </div>

        @if (session('status'))
            <div class="mb-4 px-4 py-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-400 text-sm" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($loginError)
            <div class="mb-4 px-4 py-3 rounded-lg border border-red-200 bg-red-50 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/50 dark:text-red-400" role="alert">
                {{ $loginError }}
            </div>
        @endif

        <a
            href="{{ route('sso.redirect') }}"
            class="flex w-full items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-(--focus-ring)"
            style="background-color: var(--brand-primary); color: #fff;"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z" />
            </svg>
            Entrar com a conta institucional
        </a>

        <div class="mt-6" x-data="{ open: $wire.entangle('showPasswordForm') }">
            <div class="text-center">
                <button
                    type="button"
                    @click="open = ! open"
                    :aria-expanded="open"
                    aria-controls="admin-password-form"
                    class="text-sm hover:underline"
                    style="color: var(--text-muted);"
                >
                    Acesso do administrador (e-mail e senha)
                </button>
            </div>

            <form id="admin-password-form" x-show="open" x-cloak wire:submit="submit" class="space-y-5 mt-5">
                <x-ui.input wire:model="email" id="email" type="email" autocomplete="email" label="E-mail" />
                <x-ui.input wire:model="password" id="password" type="password" autocomplete="current-password" label="Senha" :error="$errors->first('password')" />
                <x-ui.checkbox label="Manter conectado" wire:model="remember" id="remember" />

                <x-ui.button type="submit" loading="{{ false }}" class="w-full" wire:loading.attr="disabled">
                    <span wire:loading.remove>Entrar</span>
                    <span wire:loading>Autenticando...</span>
                </x-ui.button>
            </form>
        </div>
    </div>
</div>
