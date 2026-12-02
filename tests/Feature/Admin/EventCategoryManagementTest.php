<?php

use App\Livewire\Admin\Events\EventCategoryForm;
use App\Livewire\Admin\Events\EventIndex;
use App\Models\Event;
use App\Models\EventCategory;
use Livewire\Livewire;

test('creating a category saves its name and color', function () {
    actingAsRole('Administrador');

    Livewire::test(EventCategoryForm::class)
        ->set('name', 'Audiência')
        ->set('color', '#9333ea')
        ->call('save')
        ->assertHasNoErrors();

    $category = EventCategory::where('name', 'Audiência')->first();
    expect($category)->not->toBeNull()
        ->and($category->color)->toBe('#9333ea');
});

test('creating a category with an invalid color is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(EventCategoryForm::class)
        ->set('name', 'Audiência')
        ->set('color', 'nao-e-um-hex')
        ->call('save')
        ->assertHasErrors(['color']);

    expect(EventCategory::where('name', 'Audiência')->exists())->toBeFalse();
});

test('editing a category updates its name and color', function () {
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create(['name' => 'Antiga', 'color' => '#111111']);

    Livewire::test(EventCategoryForm::class, ['category' => $category])
        ->set('name', 'Nova')
        ->set('color', '#222222')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->refresh()->name)->toBe('Nova')
        ->and($category->color)->toBe('#222222');
});

test('a Defensor cannot create or edit a category', function () {
    actingAsRole('Defensor');

    Livewire::test(EventCategoryForm::class)
        ->set('name', 'Audiência')
        ->set('color', '#9333ea')
        ->call('save')
        ->assertStatus(403);

    expect(EventCategory::where('name', 'Audiência')->exists())->toBeFalse();
});

test('an Administrador can delete a category', function () {
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventIndex::class)->call('deleteCategory', $category->id);

    expect(EventCategory::find($category->id))->toBeNull();
});

test('a Defensor cannot delete a category', function () {
    actingAsRole('Defensor');
    $category = EventCategory::factory()->create();

    Livewire::test(EventIndex::class)->call('deleteCategory', $category->id)->assertStatus(403);

    expect(EventCategory::find($category->id))->not->toBeNull();
});

test('renders the delete confirmation of a category as a JS-escaped string, so quotes in its name cannot break it', function () {
    actingAsRole('Administrador');
    EventCategory::factory()->create(['name' => 'Reuniao d\'Avila "VIP"']);

    $this->get(route('admin.events.index'))
        ->assertOk()
        ->assertSee('confirmAction(\'Excluir a categoria \\u0022Reuniao d\\u0027Avila \\u0022VIP\\u0022\\u0022?\'', false);
});

test('deleting a category keeps its events, which lose the category and fall back to their own color', function () {
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create(['color' => '#9333ea']);
    $event = Event::factory()->create(['event_category_id' => $category->id, 'color' => '#111111']);

    Livewire::test(EventIndex::class)->call('deleteCategory', $category->id);

    expect($event->refresh()->event_category_id)->toBeNull()
        ->and($event->colorHex())->toBe('#111111');
});
