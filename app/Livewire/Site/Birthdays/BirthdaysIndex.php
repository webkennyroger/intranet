<?php

namespace App\Livewire\Site\Birthdays;

use App\Enums\UserStatus;
use App\Models\BirthdayBanner;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Página de aniversariantes: exibe o banner comemorativo do mês escolhido,
 * cadastrado no admin (se houver um publicado), e abaixo dele a lista dos
 * usuários que fazem aniversário naquele mês, a partir de `users.birth_date`.
 * Por padrão mostra o mês atual; o seletor de meses permite ver os outros 11
 * (o mês escolhido fica na URL, em `?mes=`).
 */
class BirthdaysIndex extends Component
{
    /** Mês escolhido (1-12) vindo da URL; texto porque a URL é entrada do usuário. */
    #[Url(as: 'mes')]
    public string $month = '';

    /**
     * Troca o mês exibido. Valores fora de 1-12 são ignorados.
     */
    public function selectMonth(int $month): void
    {
        if ($month >= 1 && $month <= 12) {
            $this->month = (string) $month;
        }
    }

    /**
     * Mês exibido: o escolhido, se for um número de 1 a 12, senão o mês atual
     * (cobre `?mes=` ausente, vazio ou adulterado).
     */
    private function selectedMonth(Carbon $today): int
    {
        $month = filter_var($this->month, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);

        return $month === false ? $today->month : $month;
    }

    /**
     * Usuários ativos (nem bloqueados nem excluídos) com aniversário no mês
     * `$month`, ordenados pelo dia e, no mesmo dia, pelo nome. Quem não tem
     * data de nascimento fica de fora. Só o dia e o mês aparecem na tela, e
     * quem nasceu em 29/02 aparece em fevereiro de qualquer ano, com o dia 29.
     *
     * @return Collection<int, User>
     */
    private function birthdayUsers(int $month): Collection
    {
        return User::query()
            ->where('status', UserStatus::Active)
            ->whereMonth('birth_date', $month)
            ->orderBy('name')
            ->get(['id', 'name', 'birth_date'])
            ->sortBy(fn (User $user): int => $user->birth_date->day)
            ->values();
    }

    public function render(): View
    {
        $today = today();
        $month = $this->selectedMonth($today);

        return view('livewire.site.birthdays.birthdays-index', [
            'banner' => BirthdayBanner::where('month', $month)
                ->where('is_published', true)
                ->first(),
            'birthdayUsers' => $this->birthdayUsers($month),
            'today' => $today,
            'selectedMonth' => $month,
            'monthName' => mb_strtolower(BirthdayBanner::monthNames()[$month]),
            'monthNames' => BirthdayBanner::monthNames(),
        ]);
    }
}
