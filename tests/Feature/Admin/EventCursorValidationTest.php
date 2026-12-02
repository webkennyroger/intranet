<?php

use App\Livewire\Admin\Events\EventIndex;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use Livewire\Livewire;

dataset('invalid calendar cursors', [
    'free text' => 'not-a-date',
    'impossible month and day' => '2026-13-45',
    'day that does not exist in the month' => '2026-02-31',
    'date followed by a time' => '2026-03-15 10:00',
    'relative expression' => 'tomorrow',
    'unpadded date' => '2026-3-5',
    'script payload' => "2026-03-15');alert(1);//",
]);

test('opens the admin calendar on today instead of failing when the cursor in the URL is not a valid date', function (string $cursor) {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    $this->get(route('admin.events.index', ['cursor' => $cursor]))
        ->assertOk()
        ->assertSee('Março de 2026');
})->with('invalid calendar cursors');

test('replaces an invalid cursor in the URL with today when the page mounts', function (string $cursor) {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::withQueryParams(['cursor' => $cursor])
        ->test(EventIndex::class)
        ->assertSet('cursor', '2026-03-15');
})->with('invalid calendar cursors');

test('falls back to the month view when the view in the URL is not one of the calendar views', function () {
    actingAsRole('Administrador');

    Livewire::withQueryParams(['calendarView' => 'bogus'])
        ->test(EventIndex::class)
        ->assertSet('calendarView', 'month');
});

test('keeps a valid cursor and view from the URL', function () {
    actingAsRole('Administrador');

    Livewire::withQueryParams(['cursor' => '2026-07-04', 'calendarView' => 'week'])
        ->test(EventIndex::class)
        ->assertSet('cursor', '2026-07-04')
        ->assertSet('calendarView', 'week');
});

test('still renders every view with today\'s period when the cursor is tampered with after the page loaded', function (string $view, string $period) {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::test(EventIndex::class)
        ->set('calendarView', $view)
        ->set('cursor', 'not-a-date')
        ->assertSee($period);
})->with([
    'year' => ['year', '2026'],
    'month' => ['month', 'Março de 2026'],
    'week' => ['week', '15 de mar – 21 de mar de 2026'],
    'day' => ['day', '15 de março de 2026'],
    'list' => ['list', 'Março de 2026'],
]);

test('still renders the month view when the view is tampered with after the page loaded', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::test(EventIndex::class)
        ->set('calendarView', 'bogus')
        ->assertSee('Março de 2026')
        ->assertSee('Dom');
});

test('previous and next recover from a tampered cursor instead of failing', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::test(EventIndex::class)
        ->set('cursor', 'not-a-date')
        ->call('next')
        ->assertSet('cursor', '2026-04-15')
        ->set('cursor', 'not-a-date')
        ->call('previous')
        ->assertSet('cursor', '2026-02-15');
});

test('never echoes a hostile cursor into the day view markup', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    $this->get(route('admin.events.index', ['calendarView' => 'day', 'cursor' => "2026-03-15');alert(1);//"]))
        ->assertOk()
        ->assertDontSee('alert(1)', false);
});

test('rejects a date that is not in the Y-m-d format when navigating or opening the form', function (string $action, string $date) {
    actingAsRole('Administrador');

    Livewire::test(EventIndex::class)
        ->call($action, $date)
        ->assertHasErrors(['date'])
        ->assertSet('prefillStartsAt', null);
})->with([
    'goToMonth with free text' => ['goToMonth', 'amanhã'],
    'goToMonth with a time' => ['goToMonth', '2026-03-15 10:00'],
    'createOnDate with a time' => ['createOnDate', '2026-03-15 10:00'],
]);

test('quickCreate rejects a date that is not in the Y-m-d format and creates nothing', function () {
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventIndex::class)
        ->call('quickCreate', $category->id, 'Reunião', '2026-03-15 10:00')
        ->assertHasErrors(['date']);

    expect(Event::count())->toBe(0);
});

test('rescheduleEvent rejects a date that is not in the Y-m-d format and keeps the event where it was', function () {
    actingAsRole('Administrador');
    $event = Event::factory()->create(['starts_at' => '2026-03-10 14:00:00', 'ends_at' => null]);

    Livewire::test(EventIndex::class)
        ->call('rescheduleEvent', $event->id, '2026-03-15 10:00')
        ->assertHasErrors(['date']);

    expect($event->refresh()->starts_at->format('Y-m-d H:i'))->toBe('2026-03-10 14:00');
});

test('the public calendar ignores unknown query string values', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('events.index', ['cursor' => 'not-a-date', 'calendarView' => 'bogus', 'month' => '99', 'year' => 'abc']))
        ->assertOk();
});
