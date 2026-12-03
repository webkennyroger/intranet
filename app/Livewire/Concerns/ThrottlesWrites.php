<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Limite generoso (30 ações por minuto, por usuário) nas ações de escrita do
 * fórum e dos comentários, para um script não inundar o conteúdo. Passou do
 * limite, a ação não é executada e o usuário vê um aviso em pt-BR.
 */
trait ThrottlesWrites
{
    /**
     * Conta uma ação no escopo e devolve true quando o limite já foi atingido
     * (a ação deve ser ignorada). O contador é por usuário e por escopo.
     */
    protected function tooManyWrites(string $scope, int $maxPerMinute = 30): bool
    {
        $key = 'livewire-writes:'.$scope.':'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, $maxPerMinute)) {
            $this->dispatch('toast', title: 'Muitas ações', message: 'Você fez muitas ações em pouco tempo. Aguarde um instante e tente novamente.', variant: 'danger');

            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }
}
