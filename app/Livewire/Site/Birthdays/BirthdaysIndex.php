<?php

namespace App\Livewire\Site\Birthdays;

use App\Models\BirthdayBanner;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Página de aniversariantes: exibe só o banner comemorativo do mês escolhido,
 * cadastrado no admin (se houver um publicado). Por padrão mostra o mês atual;
 * o seletor de meses permite ver os outros 11 (o mês escolhido fica na URL, em
 * `?mes=`).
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

    public function render(): View
    {
        $today = today();
        $month = $this->selectedMonth($today);

        return view('livewire.site.birthdays.birthdays-index', [
            'banner' => BirthdayBanner::where('month', $month)
                ->where('is_published', true)
                ->first(),
            'today' => $today,
            'selectedMonth' => $month,
            'monthName' => mb_strtolower(BirthdayBanner::monthNames()[$month]),
            'monthNames' => BirthdayBanner::monthNames(),
        ]);
    }
}
