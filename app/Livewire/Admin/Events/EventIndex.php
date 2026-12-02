<?php

namespace App\Livewire\Admin\Events;

use App\Livewire\Concerns\BuildsCalendarGrid;
use App\Models\Event;
use App\Models\EventCategory;
use App\Services\ActivityLogger;
use App\Services\StoredFiles;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tela admin "Eventos": calendário com visões Ano/Mês/Semana/Dia/Lista,
 * navegação entre períodos, criação rápida arrastando um tipo da barra
 * lateral pro calendário (ou clicando num dia vazio), reagendamento
 * arrastando um evento pra outro dia, e edição/exclusão por evento a partir
 * do modal de visualização.
 */
class EventIndex extends Component
{
    use BuildsCalendarGrid;

    private const VIEWS = ['year', 'month', 'week', 'day', 'list'];

    /** Regra das datas que o calendário envia às ações: sempre no formato do cursor. */
    private const DATE_RULE = 'required|date_format:Y-m-d';

    #[Url]
    public string $calendarView = 'month';

    #[Url]
    public string $cursor = '';

    public ?int $editingEventId = null;

    public ?int $selectedEventId = null;

    public ?string $prefillStartsAt = null;

    public ?int $editingCategoryId = null;

    public function mount(): void
    {
        if (! in_array($this->calendarView, self::VIEWS, true)) {
            $this->calendarView = 'month';
        }

        $this->cursor = $this->cursorDate()->format('Y-m-d');
    }

    #[On('event-saved')]
    public function refreshList(): void
    {
        $this->editingEventId = null;
        $this->prefillStartsAt = null;
        $this->dispatch('close-modal', 'event-form');
    }

    #[On('event-category-saved')]
    public function refreshCategories(): void
    {
        $this->editingCategoryId = null;
        $this->dispatch('close-modal', 'event-category-form');
    }

    public function editCategory(int $categoryId): void
    {
        abort_unless(auth()->user()->can('events.update'), 403);

        $this->editingCategoryId = $categoryId;
    }

    public function closeCategoryForm(): void
    {
        $this->editingCategoryId = null;
    }

    public function deleteCategory(int $categoryId): void
    {
        abort_unless(auth()->user()->can('events.delete'), 403);

        $category = EventCategory::findOrFail($categoryId);
        $category->delete();
        $this->dispatch('toast', title: 'Categoria', message: 'Categoria excluída com sucesso.', variant: 'danger');
    }

    public function setView(string $view): void
    {
        abort_unless(in_array($view, self::VIEWS, true), 404);

        $this->calendarView = $view;
    }

    public function goToToday(): void
    {
        $this->cursor = now()->format('Y-m-d');
    }

    public function goToMonth(string $date): void
    {
        validator(['date' => $date], ['date' => self::DATE_RULE])->validate();

        $this->cursor = $date;
        $this->calendarView = 'month';
    }

    public function previous(): void
    {
        $date = $this->cursorDate();

        $this->cursor = match ($this->calendarView) {
            'year' => $date->subYearNoOverflow()->format('Y-m-d'),
            'week' => $date->subWeek()->format('Y-m-d'),
            'day' => $date->subDay()->format('Y-m-d'),
            default => $date->subMonthNoOverflow()->format('Y-m-d'),
        };
    }

    public function next(): void
    {
        $date = $this->cursorDate();

        $this->cursor = match ($this->calendarView) {
            'year' => $date->addYearNoOverflow()->format('Y-m-d'),
            'week' => $date->addWeek()->format('Y-m-d'),
            'day' => $date->addDay()->format('Y-m-d'),
            default => $date->addMonthNoOverflow()->format('Y-m-d'),
        };
    }

    public function edit(int $eventId): void
    {
        abort_unless(auth()->user()->can('events.update'), 403);

        $this->editingEventId = $eventId;
        $this->prefillStartsAt = null;
    }

    public function closeForm(): void
    {
        $this->editingEventId = null;
        $this->prefillStartsAt = null;
    }

    public function viewEvent(int $eventId): void
    {
        $this->selectedEventId = $eventId;
    }

    public function createOnDate(string $date): void
    {
        abort_unless(auth()->user()->can('events.create'), 403);

        validator(['date' => $date], ['date' => self::DATE_RULE])->validate();

        $this->editingEventId = null;
        $this->prefillStartsAt = $date;
        $this->dispatch('open-modal', 'event-form');
    }

    public function quickCreate(int $categoryId, string $label, string $date): void
    {
        abort_unless(auth()->user()->can('events.create'), 403);

        validator(
            ['categoryId' => $categoryId, 'label' => $label, 'date' => $date],
            [
                'categoryId' => 'required|exists:categories,id,type,event',
                'label' => 'required|string|max:255',
                'date' => self::DATE_RULE,
            ]
        )->validate();

        $event = Event::create([
            'title' => $label,
            'event_category_id' => $categoryId,
            'starts_at' => $date.' 09:00:00',
            'is_published' => true,
            'order' => (Event::max('order') ?? 0) + 1,
        ]);

        ActivityLogger::created($event);

        $this->editingEventId = $event->id;
        $this->prefillStartsAt = null;
        $this->dispatch('open-modal', 'event-form');
        $this->dispatch('toast', title: 'Evento', message: 'Evento criado com sucesso.', variant: 'success');
    }

    /**
     * Arrastar um evento já existente pra outro dia: mantém o horário e a
     * duração originais, só muda a data.
     */
    public function rescheduleEvent(int $eventId, string $date): void
    {
        abort_unless(auth()->user()->can('events.update'), 403);

        validator(['date' => $date], ['date' => self::DATE_RULE])->validate();

        $event = Event::findOrFail($eventId);
        $newStartsAt = Carbon::parse($date)->setTime(
            $event->starts_at->hour,
            $event->starts_at->minute,
            $event->starts_at->second,
        );

        $data = ['starts_at' => $newStartsAt];

        if ($event->ends_at) {
            $durationSeconds = $event->ends_at->getTimestamp() - $event->starts_at->getTimestamp();
            $data['ends_at'] = $newStartsAt->copy()->addSeconds($durationSeconds);
        }

        $changes = ActivityLogger::diff($event, $data);
        $event->update($data);
        if ($changes !== []) {
            ActivityLogger::updated($event, $changes);
        }

        $this->dispatch('toast', title: 'Evento', message: 'Evento reagendado com sucesso.', variant: 'success');
    }

    public function delete(int $eventId): void
    {
        abort_unless(auth()->user()->can('events.delete'), 403);

        $event = Event::findOrFail($eventId);
        $event->delete();
        ActivityLogger::deleted($event);
        StoredFiles::deleteIfUnreferenced($event->cover_image);
        StoredFiles::deleteIfUnreferenced($event->file_path);
        $this->selectedEventId = null;
        $this->dispatch('close-modal', 'event-view');
        $this->dispatch('toast', title: 'Evento', message: 'Evento excluído com sucesso.', variant: 'danger');
    }

    /**
     * Data do cursor. Um valor que não seja uma data "Y-m-d" de verdade (URL
     * editada à mão, requisição adulterada) vale "hoje" em vez de derrubar a
     * tela: é por isso que nada aqui usa Carbon::parse() direto no cursor.
     */
    private function cursorDate(): Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $this->cursor, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return Carbon::create((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        }

        return today();
    }

    #[Computed]
    public function editingEvent(): ?Event
    {
        return $this->editingEventId ? Event::with('category')->find($this->editingEventId) : null;
    }

    #[Computed]
    public function selectedEvent(): ?Event
    {
        return $this->selectedEventId ? Event::with('category')->find($this->selectedEventId) : null;
    }

    #[Computed]
    public function editingCategory(): ?EventCategory
    {
        return $this->editingCategoryId ? EventCategory::find($this->editingCategoryId) : null;
    }

    /**
     * @return Collection<int, EventCategory>
     */
    #[Computed]
    public function eventCategories(): Collection
    {
        return EventCategory::orderBy('order')->get();
    }

    #[Computed]
    public function periodLabel(): string
    {
        $date = $this->cursorDate();

        return match ($this->calendarView) {
            'year' => $date->locale('pt_BR')->isoFormat('YYYY'),
            'week' => $date->copy()->startOfWeek(Carbon::SUNDAY)->locale('pt_BR')->isoFormat('DD [de] MMM').' – '.$date->copy()->endOfWeek(Carbon::SATURDAY)->locale('pt_BR')->isoFormat('DD [de] MMM [de] YYYY'),
            'day' => $date->locale('pt_BR')->isoFormat('DD [de] MMMM [de] YYYY'),
            default => $date->locale('pt_BR')->isoFormat('MMMM [de] YYYY'),
        };
    }

    /**
     * @return Collection<int, Collection<int, array>>
     */
    #[Computed]
    public function monthWeeks(): Collection
    {
        $firstOfMonth = $this->cursorDate()->startOfMonth();

        $events = Event::with('category')->whereBetween('starts_at', [
            $firstOfMonth->copy()->startOfWeek(Carbon::SUNDAY),
            $firstOfMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY),
        ])->orderBy('starts_at')->get()->groupBy(fn (Event $event) => $event->starts_at->format('Y-m-d'));

        return $this->buildWeeks($firstOfMonth, $events);
    }

    /**
     * 12 mini-grades (uma por mês do ano do cursor), cada uma no mesmo
     * formato de buildWeeks() — uma única consulta cobrindo o ano inteiro,
     * fatiada em memória por mês, em vez de 12 consultas separadas.
     *
     * @return Collection<int, array{label: string, weeks: Collection}>
     */
    #[Computed]
    public function yearMonths(): Collection
    {
        $year = $this->cursorDate()->year;

        $events = Event::with('category')->whereBetween('starts_at', [
            Carbon::create($year, 1, 1)->startOfWeek(Carbon::SUNDAY),
            Carbon::create($year, 12, 31)->endOfWeek(Carbon::SATURDAY),
        ])->orderBy('starts_at')->get()->groupBy(fn (Event $event) => $event->starts_at->format('Y-m-d'));

        return collect(range(1, 12))->map(function (int $month) use ($year, $events) {
            $firstOfMonth = Carbon::create($year, $month, 1);

            return [
                'label' => $firstOfMonth->locale('pt_BR')->isoFormat('MMMM'),
                'weeks' => $this->buildWeeks($firstOfMonth, $events),
            ];
        });
    }

    /**
     * @return Collection<int, array{date: Carbon, isToday: bool, events: Collection<int, Event>}>
     */
    #[Computed]
    public function weekDays(): Collection
    {
        $startOfWeek = $this->cursorDate()->startOfWeek(Carbon::SUNDAY);
        $endOfWeek = $startOfWeek->copy()->endOfWeek(Carbon::SATURDAY);

        $events = Event::with('category')->whereBetween('starts_at', [$startOfWeek, $endOfWeek])->orderBy('starts_at')->get();

        return collect(range(0, 6))->map(function (int $i) use ($startOfWeek, $events) {
            $date = $startOfWeek->copy()->addDays($i);

            return [
                'date' => $date,
                'isToday' => $date->isToday(),
                'events' => $events->filter(fn (Event $event) => $event->starts_at->isSameDay($date))->values(),
            ];
        });
    }

    /**
     * @return Collection<int, Event>
     */
    #[Computed]
    public function dayEvents(): Collection
    {
        return Event::with('category')->whereDate('starts_at', $this->cursorDate())->orderBy('starts_at')->get();
    }

    /**
     * @return Collection<string, Collection<int, Event>>
     */
    #[Computed]
    public function listGroups(): Collection
    {
        $firstOfMonth = $this->cursorDate()->startOfMonth();

        return Event::with('category')->whereBetween('starts_at', [$firstOfMonth, $firstOfMonth->copy()->endOfMonth()])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Event $event) => $event->starts_at->format('Y-m-d'));
    }

    /**
     * @return Collection<int, Event>
     */
    #[Computed]
    public function upcomingEvents(): Collection
    {
        return Event::with('category')->whereDate('starts_at', '>=', today())->orderBy('starts_at')->limit(5)->get();
    }

    public function render()
    {
        return view('livewire.admin.events.event-index')->layout('layouts.admin', ['title' => 'Eventos']);
    }
}
