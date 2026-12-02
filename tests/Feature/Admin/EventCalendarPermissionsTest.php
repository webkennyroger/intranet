<?php

use App\Livewire\Admin\Events\EventIndex;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

/**
 * Autentica um usuário que tem "events.view" e só as outras permissões de
 * eventos informadas — para provar o que cada nível de acesso enxerga e
 * consegue fazer no calendário (o papel Administrador tem todas).
 */
function actingAsEventUser(string ...$permissions): User
{
    test()->seed(AclSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('events.view', ...$permissions);
    test()->actingAs($user);

    return $user;
}

test('gates each calendar action by its own permission, even for a user who has all the others', function (string $needed, string $action, array $arguments) {
    actingAsEventUser(...array_diff(['events.create', 'events.update', 'events.delete'], [$needed]));

    Livewire::test(EventIndex::class)
        ->call($action, ...$arguments)
        ->assertForbidden();
})->with([
    'rescheduleEvent needs update' => ['events.update', 'rescheduleEvent', [1, '2026-03-20']],
    'edit needs update' => ['events.update', 'edit', [1]],
    'editCategory needs update' => ['events.update', 'editCategory', [1]],
    'quickCreate needs create' => ['events.create', 'quickCreate', [1, 'Reunião', '2026-03-20']],
    'createOnDate needs create' => ['events.create', 'createOnDate', ['2026-03-20']],
    'delete needs delete' => ['events.delete', 'delete', [1]],
    'deleteCategory needs delete' => ['events.delete', 'deleteCategory', [1]],
]);

test('lets an Administrador open the edit forms', function () {
    actingAsRole('Administrador');
    $event = Event::factory()->create();
    $category = EventCategory::factory()->create();

    Livewire::test(EventIndex::class)
        ->call('edit', $event->id)
        ->assertSet('editingEventId', $event->id)
        ->call('editCategory', $category->id)
        ->assertSet('editingCategoryId', $category->id);
});

test('shows a user who can only view events the calendar without any create, edit or drag affordance', function () {
    actingAsEventUser();
    $this->travelTo('2026-03-15 10:00:00');
    EventCategory::factory()->create(['name' => 'Reunião Interna']);
    Event::factory()->create(['title' => 'Palestra Aberta', 'starts_at' => '2026-03-17 09:00:00']);

    $this->get(route('admin.events.index'))
        ->assertOk()
        ->assertSee('Palestra Aberta')
        ->assertDontSee('Criar novo evento')
        ->assertDontSee('Nova categoria')
        ->assertDontSee('Reunião Interna')
        ->assertDontSee('draggable="true"', false)
        ->assertDontSee('x-on:drop', false)
        ->assertDontSee('createOnDate', false)
        ->assertDontSee("'event-form'", false)
        ->assertDontSee("'event-category-form'", false);
});

test('does not offer edit or delete buttons in the event view modal to a user who can only view events', function () {
    actingAsEventUser();
    $event = Event::factory()->create(['title' => 'Palestra Aberta']);

    Livewire::test(EventIndex::class)
        ->call('viewEvent', $event->id)
        ->assertSee('Palestra Aberta')
        ->assertDontSee('wire:click="edit(', false)
        ->assertDontSee('$wire.delete(', false);
});

test('shows an Administrador every create, edit and drag affordance of the calendar', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');
    EventCategory::factory()->create(['name' => 'Reunião Interna']);
    Event::factory()->create(['title' => 'Palestra Aberta', 'starts_at' => '2026-03-17 09:00:00']);

    $this->get(route('admin.events.index'))
        ->assertOk()
        ->assertSee('Criar novo evento')
        ->assertSee('Nova categoria')
        ->assertSee('Reunião Interna')
        ->assertSee('draggable="true"', false)
        ->assertSee('x-on:drop', false)
        ->assertSee('createOnDate', false)
        ->assertSee("'event-form'", false)
        ->assertSee("'event-category-form'", false);
});

test('lets a user who can only update events drag them to another day but not create events from the calendar', function () {
    actingAsEventUser('events.update');
    $this->travelTo('2026-03-15 10:00:00');
    Event::factory()->create(['title' => 'Palestra Aberta', 'starts_at' => '2026-03-17 09:00:00']);

    $this->get(route('admin.events.index'))
        ->assertOk()
        ->assertSee('draggable="true"', false)
        ->assertSee('\u0022type\u0022:\u0022event\u0022', false)
        ->assertSee('x-on:drop', false)
        ->assertDontSee('createOnDate', false)
        ->assertDontSee('Criar novo evento');
});

test('lets a user who can only create events start one from a day but not drag existing events', function () {
    actingAsEventUser('events.create');
    $this->travelTo('2026-03-15 10:00:00');
    Event::factory()->create(['title' => 'Palestra Aberta', 'starts_at' => '2026-03-17 09:00:00']);

    $this->get(route('admin.events.index'))
        ->assertOk()
        ->assertSee('Criar novo evento')
        ->assertSee('createOnDate', false)
        ->assertDontSee('\u0022type\u0022:\u0022event\u0022', false);
});

test('only renders the drop targets of the week and day views for users who can change events', function (string $view) {
    actingAsEventUser();

    Livewire::test(EventIndex::class)
        ->set('calendarView', $view)
        ->assertDontSee('x-on:drop', false);
})->with(['week', 'day']);

test('renders the drop targets of the week and day views for an Administrador', function (string $view) {
    actingAsRole('Administrador');

    Livewire::test(EventIndex::class)
        ->set('calendarView', $view)
        ->assertSee('x-on:drop', false);
})->with(['week', 'day']);
