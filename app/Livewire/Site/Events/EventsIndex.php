<?php

namespace App\Livewire\Site\Events;

use App\Livewire\Concerns\BuildsCalendarGrid;
use App\Models\Event;
use Carbon\Carbon;
use Livewire\Component;

/**
 * Página de eventos/agenda: calendário mensal com os eventos publicados,
 * navegável entre meses.
 */
class EventsIndex extends Component
{
    use BuildsCalendarGrid;

    public int $month;

    public int $year;

    public function mount(): void
    {
        $this->month = now()->month;
        $this->year = now()->year;
    }

    /**
     * `month` e `year` são propriedades públicas (o cliente pode forjá-las):
     * valores fora do calendário voltam para um intervalo válido, senão o
     * Carbon lançaria exceção e a página daria erro 500.
     */
    private function clampPeriod(): void
    {
        $this->month = min(12, max(1, $this->month));
        $this->year = min(2100, max(1900, $this->year));
    }

    public function previousMonth(): void
    {
        $this->clampPeriod();

        $date = Carbon::create($this->year, $this->month, 1)->subMonth();
        $this->month = $date->month;
        $this->year = $date->year;
    }

    public function nextMonth(): void
    {
        $this->clampPeriod();

        $date = Carbon::create($this->year, $this->month, 1)->addMonth();
        $this->month = $date->month;
        $this->year = $date->year;
    }

    public function goToToday(): void
    {
        $this->month = now()->month;
        $this->year = now()->year;
    }

    public function render()
    {
        $this->clampPeriod();

        $firstOfMonth = Carbon::create($this->year, $this->month, 1);

        $monthEvents = Event::with('category')
            ->where('is_published', true)
            ->whereBetween('starts_at', [
                $firstOfMonth->copy()->startOfWeek(Carbon::SUNDAY),
                $firstOfMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY),
            ])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Event $event) => $event->starts_at->format('Y-m-d'));

        $upcomingEvents = Event::with('category')
            ->where('is_published', true)
            ->whereDate('starts_at', '>=', today())
            ->orderBy('starts_at')
            ->limit(6)
            ->get();

        return view('livewire.site.events.events-index', [
            'weeks' => $this->buildWeeks($firstOfMonth, $monthEvents),
            'monthLabel' => $firstOfMonth->locale('pt_BR')->isoFormat('MMMM [de] YYYY'),
            'upcomingEvents' => $upcomingEvents,
        ]);
    }
}
