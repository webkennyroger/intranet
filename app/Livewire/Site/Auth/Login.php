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
 * Formulário de login público. Valida credenciais, aplica rate limiting
 * contra tentativas repetidas, bloqueia contas inativas/bloqueadas e,
 * se tudo passar, autentica o usuário e o leva ao painel (quem tem acesso
 * a ele) ou ao site.
 */
class Login extends Component
{
    #[Validate('required|email', as: 'e-mail')]
    public string $email = '';

    #[Validate('required|min:6', as: 'senha')]
    public string $password = '';

    public bool $remember = false;

    public function submit(): void
    {
        $this->validate();

        if (RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            $seconds = RateLimiter::availableIn($this->throttleKey());
            $this->addError('email', "Muitas tentativas de login. Tente novamente em {$seconds} segundos.");

            return;
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());
            $this->addError('email', 'E-mail ou senha inválidos.');

            return;
        }

        $user = Auth::user();

        if (! $user->isActive()) {
            Auth::logout();
            RateLimiter::hit($this->throttleKey());
            $this->addError('email', $this->statusDeniedMessage($user->status));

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
