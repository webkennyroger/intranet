<?php

use App\Livewire\Admin\Events\EventIndex;
use App\Models\Event;
use Carbon\Carbon;
use Livewire\Livewire;

// O primeiro teste troca o locale global do Carbon para inglês (o que ocorreria se
// o APP_LOCALE não fosse pt_BR) e o restaura no finally: as datas do módulo não
// podem depender dele, porque ->format()/translatedFormat() com nome de mês ou
// dia sairiam em inglês. Precisa ser uma requisição HTTP de verdade — a cada
// requisição do Livewire (set/call) o locale do app é reaplicado ao Carbon.

test('writes the period, month and weekday names of every admin calendar view in Portuguese even when the app locale is English', function (string $view, array $expected) {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');
    Event::factory()->create(['title' => 'Reunião Geral', 'starts_at' => '2026-03-17 09:30:00', 'ends_at' => '2026-03-17 11:30:00']);

    Carbon::setLocale('en');

    try {
        $this->get(route('admin.events.index', ['calendarView' => $view, 'cursor' => '2026-03-17']))
            ->assertOk()
            ->assertSee($expected);
    } finally {
        Carbon::setLocale(config('app.locale'));
    }
})->with([
    'year view' => ['year', ['Janeiro', 'Março', 'Dezembro']],
    'month view' => ['month', ['Março de 2026', '17 de março de 2026']],
    'week view' => ['week', ['15 de mar – 21 de mar de 2026', 'Ter, 17/03', '09:30 Reunião Geral']],
    'day view' => ['day', ['17 de março de 2026', '09:30 — Reunião Geral']],
    'list view' => ['list', ['Março de 2026', '17 de março de 2026', 'Terça-feira', '09:30']],
]);

test('writes the date and time of the event shown in the view modal in Portuguese', function () {
    actingAsRole('Administrador');
    $event = Event::factory()->create(['starts_at' => '2026-03-17 09:30:00', 'ends_at' => '2026-03-17 11:30:00']);

    Livewire::test(EventIndex::class)
        ->call('viewEvent', $event->id)
        ->assertSee('17 de março de 2026 · 09:30')
        ->assertSee('às 11:30');
});
