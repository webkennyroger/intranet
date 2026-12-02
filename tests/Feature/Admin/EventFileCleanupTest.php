<?php

use App\Livewire\Admin\Events\EventForm;
use App\Livewire\Admin\Events\EventIndex;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('deleting an event removes its cover image and its attachment from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $event = Event::factory()->create(['cover_image' => 'events/abc/capa.jpg', 'file_path' => 'events/abc/programacao.pdf']);
    Storage::disk('public')->put('events/abc/capa.jpg', 'capa');
    Storage::disk('public')->put('events/abc/programacao.pdf', 'programacao');

    Livewire::test(EventIndex::class)->call('delete', $event->id);

    $this->assertModelMissing($event);
    Storage::disk('public')->assertMissing(['events/abc/capa.jpg', 'events/abc/programacao.pdf']);
});

test('deleting an event keeps the files that another record still uses', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $event = Event::factory()->create(['cover_image' => 'events/abc/capa.jpg', 'file_path' => 'documents/edital.pdf']);
    Event::factory()->create(['cover_image' => 'events/abc/capa.jpg']);
    Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put('events/abc/capa.jpg', 'capa');
    Storage::disk('public')->put('documents/edital.pdf', 'edital');

    Livewire::test(EventIndex::class)->call('delete', $event->id);

    $this->assertModelMissing($event);
    Storage::disk('public')->assertExists(['events/abc/capa.jpg', 'documents/edital.pdf']);
});

test('deleting an event without files does not fail', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $event = Event::factory()->create(['cover_image' => null, 'file_path' => null]);

    Livewire::test(EventIndex::class)->call('delete', $event->id)->assertHasNoErrors();

    $this->assertModelMissing($event);
});

test('uploading a new cover image deletes the old one from the disk and keeps the new one', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create(['event_category_id' => $category->id, 'cover_image' => 'events/abc/capa-antiga.jpg']);
    Storage::disk('public')->put('events/abc/capa-antiga.jpg', 'antiga');

    Livewire::test(EventForm::class, ['event' => $event])
        ->set('coverImage', UploadedFile::fake()->image('capa-nova.jpg', 800, 400))
        ->call('save')
        ->assertHasNoErrors();

    $event->refresh();
    expect($event->cover_image)->not->toBe('events/abc/capa-antiga.jpg');
    Storage::disk('public')->assertMissing('events/abc/capa-antiga.jpg');
    Storage::disk('public')->assertExists($event->cover_image);
});

test('uploading a new attachment deletes the old one from the disk and keeps the new one', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create(['event_category_id' => $category->id, 'file_path' => 'events/abc/programacao-antiga.pdf']);
    Storage::disk('public')->put('events/abc/programacao-antiga.pdf', 'antiga');

    Livewire::test(EventForm::class, ['event' => $event])
        ->set('file', UploadedFile::fake()->create('programacao-nova.pdf', 100))
        ->call('save')
        ->assertHasNoErrors();

    $event->refresh();
    expect($event->file_path)->not->toBe('events/abc/programacao-antiga.pdf');
    Storage::disk('public')->assertMissing('events/abc/programacao-antiga.pdf');
    Storage::disk('public')->assertExists($event->file_path);
});

test('removing the cover image and the attachment of an event deletes both files from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create([
        'event_category_id' => $category->id,
        'cover_image' => 'events/abc/capa.jpg',
        'file_path' => 'events/abc/programacao.pdf',
    ]);
    Storage::disk('public')->put('events/abc/capa.jpg', 'capa');
    Storage::disk('public')->put('events/abc/programacao.pdf', 'programacao');

    Livewire::test(EventForm::class, ['event' => $event])
        ->call('removeCoverImage')
        ->call('removeFile')
        ->call('save')
        ->assertHasNoErrors();

    $event->refresh();
    expect($event->cover_image)->toBeNull()
        ->and($event->file_path)->toBeNull();
    Storage::disk('public')->assertMissing(['events/abc/capa.jpg', 'events/abc/programacao.pdf']);
});

test('replacing a file that another record still uses keeps it on the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create([
        'event_category_id' => $category->id,
        'cover_image' => 'events/abc/capa-compartilhada.jpg',
        'file_path' => 'documents/edital.pdf',
    ]);
    Event::factory()->create(['cover_image' => 'events/abc/capa-compartilhada.jpg']);
    Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put('events/abc/capa-compartilhada.jpg', 'capa');
    Storage::disk('public')->put('documents/edital.pdf', 'edital');

    Livewire::test(EventForm::class, ['event' => $event])
        ->set('coverImage', UploadedFile::fake()->image('capa-nova.jpg', 800, 400))
        ->set('file', UploadedFile::fake()->create('programacao-nova.pdf', 100))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists(['events/abc/capa-compartilhada.jpg', 'documents/edital.pdf']);
});

test('switching to a file of the library deletes only the old attachment and never the one that was picked', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create(['event_category_id' => $category->id, 'file_path' => 'events/abc/programacao-antiga.pdf']);
    Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put('events/abc/programacao-antiga.pdf', 'antiga');
    Storage::disk('public')->put('documents/edital.pdf', 'edital');

    Livewire::test(EventForm::class, ['event' => $event])
        ->call('pickExistingFile', 'documents/edital.pdf')
        ->call('save')
        ->assertHasNoErrors();

    expect($event->refresh()->file_path)->toBe('documents/edital.pdf');
    Storage::disk('public')->assertMissing('events/abc/programacao-antiga.pdf');
    Storage::disk('public')->assertExists('documents/edital.pdf');
});

test('keeps the files of an event untouched when the form is saved without changing them', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $event = Event::factory()->create([
        'event_category_id' => $category->id,
        'cover_image' => 'events/abc/capa.jpg',
        'file_path' => 'events/abc/programacao.pdf',
    ]);
    Storage::disk('public')->put('events/abc/capa.jpg', 'capa');
    Storage::disk('public')->put('events/abc/programacao.pdf', 'programacao');

    Livewire::test(EventForm::class, ['event' => $event])
        ->set('title', 'Título Atualizado')
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists(['events/abc/capa.jpg', 'events/abc/programacao.pdf']);
});

test('shows the size limit of each upload area in the event form', function () {
    actingAsRole('Administrador');

    Livewire::test(EventForm::class)
        ->assertSee('máx. 50 MB')
        ->assertSee('máx. 20 MB');
});

test('accepts an attachment above the 12 MB Livewire default, up to the 50 MB limit of the form', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventForm::class)
        ->set('title', 'Evento Com Anexo Grande')
        ->set('startsAt', '2026-11-10T09:00')
        ->set('categoryId', $category->id)
        ->set('file', UploadedFile::fake()->create('programacao.pdf', 30000))
        ->call('save')
        ->assertHasNoErrors();

    expect(Event::where('title', 'Evento Com Anexo Grande')->value('file_path'))->not->toBeNull();
});
