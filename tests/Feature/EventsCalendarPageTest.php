<?php

use App\Livewire\Site\Events\EventsIndex;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

test('the calendar shows a published event on its day in the current month', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Event::factory()->create([
        'title' => 'Evento Deste Mês',
        'is_published' => true,
        'starts_at' => now()->startOfMonth()->addDays(5),
    ]);

    $this->get(route('events.index'))->assertOk()->assertSee('Evento Deste Mês');
});

test('nextMonth and previousMonth navigate the calendar correctly', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test(EventsIndex::class);
    $startMonth = $component->get('month');
    $startYear = $component->get('year');

    $component->call('nextMonth');
    $afterNext = now()->createFromDate($startYear, $startMonth, 1)->addMonth();
    $component->assertSet('month', $afterNext->month)->assertSet('year', $afterNext->year);

    $component->call('previousMonth');
    $component->assertSet('month', $startMonth)->assertSet('year', $startYear);
});

test('goToToday resets the calendar to the current month after navigating away', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test(EventsIndex::class)
        ->call('nextMonth')
        ->call('nextMonth')
        ->call('goToToday');

    $component->assertSet('month', now()->month)->assertSet('year', now()->year);
});

test('the event detail modal includes location, description and the attached link', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Event::factory()->create([
        'title' => 'Audiência Pública',
        'location' => 'Auditório Central',
        'description' => 'Discussão aberta com a comunidade.',
        'link' => 'https://meet.exemplo.com/audiencia',
        'is_published' => true,
        'starts_at' => now()->addDays(3),
    ]);

    $this->get(route('events.index'))
        ->assertSee('Audiência Pública')
        ->assertSee('Auditório Central')
        ->assertSee('Discussão aberta com a comunidade.')
        ->assertSee('https://meet.exemplo.com/audiencia', false);
});

test('an unpublished event does not appear anywhere on the calendar page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Event::factory()->create([
        'title' => 'Evento Rascunho Oculto',
        'is_published' => false,
        'starts_at' => now()->addDays(2),
    ]);

    $this->get(route('events.index'))->assertDontSee('Evento Rascunho Oculto');
});

test('writes the month and day names of the public calendar in Portuguese even when the app locale is English', function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-03-15 10:00:00');
    Event::factory()->create([
        'title' => 'Palestra Aberta',
        'is_published' => true,
        'starts_at' => '2026-03-17 09:30:00',
        'ends_at' => '2026-03-17 11:30:00',
    ]);

    Carbon::setLocale('en');

    try {
        $this->get(route('events.index'))
            ->assertSee('março de 2026')
            ->assertSee('17 de mar · 09:30')
            ->assertSee('17 de março · 09:30')
            ->assertSee('às 11:30');
    } finally {
        Carbon::setLocale(config('app.locale'));
    }
});

test('loads the category of every listed event with the events instead of one query per event', function () {
    $this->actingAs(User::factory()->create());
    $category = EventCategory::factory()->create(['name' => 'Audiência']);
    Event::factory()->count(3)->create([
        'event_category_id' => $category->id,
        'is_published' => true,
        'starts_at' => now()->addDay(),
    ]);

    Model::preventLazyLoading();

    try {
        $this->get(route('events.index'))->assertOk()->assertSee('Audiência');
    } finally {
        Model::preventLazyLoading(false);
    }
});

test('colors each event of the public calendar with the color of its category', function () {
    $this->actingAs(User::factory()->create());
    $category = EventCategory::factory()->create(['color' => '#9333ea']);
    Event::factory()->create([
        'title' => 'Audiência Pública',
        'event_category_id' => $category->id,
        'color' => null,
        'is_published' => true,
        'starts_at' => now()->addDay(),
    ]);

    $this->get(route('events.index'))->assertSee('#9333ea', false);
});
