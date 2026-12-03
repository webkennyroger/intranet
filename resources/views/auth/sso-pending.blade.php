{{--
    Tela "Acesso aguardando liberação": para onde o login institucional (SSO)
    manda quem foi reconhecido pelo Keycloak mas cuja conta no sistema ainda não
    está ativa (pessoa nova, criada bloqueada e sem papel, ou conta bloqueada).
    Só um administrador libera o acesso e define o que a pessoa pode fazer.
    O nome vem do flash "sso_pending_name", enviado pelo KeycloakController.
--}}
@component('layouts.guest', ['title' => 'Aguardando liberação'])
    <div class="min-h-screen flex items-center justify-center px-4 py-16" style="background-color: var(--bg-base);">
        <div class="w-full max-w-md rounded-xl p-8 shadow-sm" style="background-color: var(--bg-card); border: 1px solid var(--border-color);">
            <div class="mb-6 text-center">
                <h1 class="text-2xl font-bold" style="color: var(--text-primary);">Intranet DPEMT</h1>
                <p class="text-sm mt-1" style="color: var(--text-secondary);">Defensoria Pública do Estado de Mato Grosso</p>
            </div>

            <div class="mb-5 flex justify-center">
                <div class="flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 dark:bg-amber-900/40">
                    <svg class="h-7 w-7 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z" />
                    </svg>
                </div>
            </div>

            <h2 class="mb-2 text-center text-lg font-semibold" style="color: var(--text-primary);">
                Acesso aguardando liberação
            </h2>

            <p class="text-center text-sm leading-relaxed" style="color: var(--text-secondary);">
                @if (session('sso_pending_name'))
                    <span class="font-medium" style="color: var(--text-primary);">{{ session('sso_pending_name') }}</span>,
                    sua
                @else
                    Sua
                @endif
                identificação institucional foi reconhecida, mas o acesso ao sistema
                ainda precisa ser liberado por um administrador.
            </p>

            <p class="mt-4 text-center text-sm" style="color: var(--text-muted);">
                Procure o administrador do sistema para concluir a liberação.
            </p>

            <div class="mt-6 text-center">
                <a href="{{ route('login') }}" class="text-sm hover:underline" style="color: var(--text-muted);">Voltar para o login</a>
            </div>
        </div>
    </div>
@endcomponent
