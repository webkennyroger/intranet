<?php

namespace App\Livewire\Site\Auth;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureUserIsActive;
use App\Services\PermissionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Tela de login. O acesso normal é o login institucional (SSO pelo Keycloak),
 * que não passa por este componente; aqui fica só o formulário de e-mail e
 * senha, que vale apenas para o Super Administrador — a conta de emergência,
 * para quando o Keycloak estiver fora do ar. Quem tem outro papel e acerta a
 * senha é mandado para o login institucional. Valida as credenciais, aplica
 * rate limiting contra tentativas repetidas, bloqueia contas bloqueadas e, se
 * tudo passar, autentica e leva ao painel ou ao site.
 *
 * Os erros que não são de um campo (credenciais, bloqueio, tentativas demais,
 * login institucional) ficam na chave "login", mostrada no aviso do topo.
 */
class Login extends Component
{
    #[Validate('required|email', as: 'e-mail')]
    public string $email = '';

    #[Validate('required|min:6', as: 'senha')]
    public string $password = '';

    /** Tentativas falhas por e-mail+IP e, num teto maior, só por IP, a cada minuto. */
    private const MAX_ATTEMPTS = 5;

    private const MAX_ATTEMPTS_PER_IP = 20;

    public bool $remember = false;

    /**
     * Se o formulário de e-mail e senha está aberto. Começa recolhido sob o botão
     * do login institucional e continua aberto depois de uma tentativa.
     */
    public bool $showPasswordForm = false;

    public function submit(): void
    {
        $this->showPasswordForm = true;

        $this->validate();

        // Dois limites: 5 por e-mail+IP e um teto maior só por IP, que pega quem varia o e-mail
        // a cada tentativa (o limite por e-mail sozinho nunca o alcançaria).
        foreach ([[$this->throttleKey(), self::MAX_ATTEMPTS], [$this->ipThrottleKey(), self::MAX_ATTEMPTS_PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                $this->addError('login', "Muitas tentativas de login. Tente novamente em {$seconds} segundos.");

                return;
            }
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            $this->registerFailedAttempt();
            $this->addError('login', 'E-mail ou senha inválidos.');

            return;
        }

        $user = Auth::user();

        if (! $user->isActive()) {
            Auth::logout();
            $this->registerFailedAttempt();
            $this->addError('login', $this->statusDeniedMessage($user->status));

            return;
        }

        // A senha local sobrevive só para o Super Administrador: os demais entram
        // exclusivamente pelo login institucional.
        if (! $user->isSuperAdmin()) {
            Auth::logout();
            $this->registerFailedAttempt();
            $this->addError('login', 'Sua conta entra pelo login institucional. Use o botão "Entrar com a conta institucional".');

            return;
        }

        $user->forceFill(['last_login_at' => now()])->save();

        RateLimiter::clear($this->throttleKey());
        session()->regenerate();

        // O painel admin só aceita quem tem acesso liberado a ele; usuário
        // recém-logado sem esse acesso vai pro site, em vez de cair num 403
        // do /dashboard.
        $destination = PermissionManager::canAccessAdmin($user) ? 'dashboard' : 'inicio';

        $this->redirect(route($destination), navigate: true);
    }

    private function statusDeniedMessage(UserStatus $status): string
    {
        return match ($status) {
            UserStatus::Blocked => EnsureUserIsActive::BLOCKED_MESSAGE,
            default => 'Não é possível acessar o sistema com esta conta.',
        };
    }

    private function registerFailedAttempt(): void
    {
        RateLimiter::hit($this->throttleKey());
        RateLimiter::hit($this->ipThrottleKey());
    }

    private function ipThrottleKey(): string
    {
        return 'login-ip|'.request()->ip();
    }

    private function throttleKey(): string
    {
        // Combina e-mail + IP para limitar tentativas por conta e por origem,
        // evitando que um atacante use e-mails diferentes do mesmo IP.
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }

    public function render()
    {
        return view('livewire.site.auth.login')->layout('layouts.guest');
    }
}
