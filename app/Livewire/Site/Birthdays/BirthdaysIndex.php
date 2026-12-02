<?php

namespace App\Livewire\Site\Birthdays;

use App\Enums\UserStatus;
use App\Models\BirthdayBanner;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Página de aniversariantes do mês: exibe o banner comemorativo daquele mês,
 * cadastrado no admin (se houver um publicado), e abaixo dele a lista dos
 * usuários que fazem aniversário no mês, a partir de `users.birth_date`.
 */
class BirthdaysIndex extends Component
{
    /**
     * Usuários ativos (nem bloqueados nem excluídos) com aniversário no mês de
     * `$today`, ordenados pelo dia e, no mesmo dia, pelo nome. Quem não tem
     * data de nascimento fica de fora. Só o dia e o mês aparecem na tela, e
     * quem nasceu em 29/02 aparece em fevereiro de qualquer ano, com o dia 29.
     *
     * @return Collection<int, User>
     */
    private function birthdayUsers(Carbon $today): Collection
    {
        return User::query()
            ->where('status', UserStatus::Active)
            ->whereMonth('birth_date', $today->month)
            ->orderBy('name')
            ->get(['id', 'name', 'birth_date'])
            ->sortBy(fn (User $user): int => $user->birth_date->day)
            ->values();
    }

    public function render(): View
    {
        $today = today();

        return view('livewire.site.birthdays.birthdays-index', [
            'banner' => BirthdayBanner::where('month', $today->month)
                ->where('is_published', true)
                ->first(),
            'birthdayUsers' => $this->birthdayUsers($today),
            'today' => $today,
            'monthName' => $today->locale('pt_BR')->isoFormat('MMMM'),
        ]);
    }
}
