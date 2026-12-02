<?php

use App\Livewire\Admin\Events\EventIndex;
use Livewire\Livewire;

test('moves the cursor by the unit of the current view without skipping or repeating months', function (string $view, string $cursor, string $next, string $previous) {
    actingAsRole('Administrador');

    Livewire::test(EventIndex::class)
        ->set('calendarView', $view)
        ->set('cursor', $cursor)
        ->call('next')
        ->assertSet('cursor', $next)
        ->set('cursor', $cursor)
        ->call('previous')
        ->assertSet('cursor', $previous);
})->with([
    'year view' => ['year', '2026-03-15', '2027-03-15', '2025-03-15'],
    'month view' => ['month', '2026-03-15', '2026-04-15', '2026-02-15'],
    'week view' => ['week', '2026-03-15', '2026-03-22', '2026-03-08'],
    'day view' => ['day', '2026-03-15', '2026-03-16', '2026-03-14'],
    'list view' => ['list', '2026-03-15', '2026-04-15', '2026-02-15'],
    'month view from the 31st lands on the end of the neighbour months' => ['month', '2026-03-31', '2026-04-30', '2026-02-28'],
    'month view from January 31st' => ['month', '2026-01-31', '2026-02-28', '2025-12-31'],
    'year view from a leap day' => ['year', '2028-02-29', '2029-02-28', '2027-02-28'],
]);

test('goToToday brings the cursor back to the current day', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::test(EventIndex::class)
        ->set('cursor', '2024-01-01')
        ->call('goToToday')
        ->assertSet('cursor', '2026-03-15');
});

test('goToMonth opens the month view on the given day', function () {
    actingAsRole('Administrador');

    Livewire::test(EventIndex::class)
        ->set('calendarView', 'year')
        ->call('goToMonth', '2026-07-04')
        ->assertHasNoErrors()
        ->assertSet('cursor', '2026-07-04')
        ->assertSet('calendarView', 'month');
});

test('setView rejects a view that does not exist with 404', function () {
    actingAsRole('Administrador');

    Livewire::test(EventIndex::class)
        ->call('setView', 'bogus')
        ->assertNotFound();
});
