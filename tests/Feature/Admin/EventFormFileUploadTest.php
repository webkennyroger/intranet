<?php

use App\Livewire\Admin\Events\EventForm;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('cover image and file persist and reload on edit', function () {
    Storage::fake('public');
    $this->seed(AclSeeder::class);
    $category = EventCategory::factory()->create();
    $user = User::factory()->create();
    $user->assignRole('Administrador');
    $this->actingAs($user);

    Livewire::test(EventForm::class)
        ->set('title', 'Evento Com Anexos')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->set('coverImage', UploadedFile::fake()->image('capa.jpg', 800, 400))
        ->set('file', UploadedFile::fake()->create('programacao.pdf', 500))
        ->call('save')
        ->assertHasNoErrors();

    $event = Event::where('title', 'Evento Com Anexos')->first();

    expect($event->cover_image)->not->toBeNull()
        ->and($event->file_path)->not->toBeNull();
    Storage::disk('public')->assertExists($event->cover_image);
    Storage::disk('public')->assertExists($event->file_path);

    // Reabre o form de edição pra esse mesmo evento, como a view faz.
    $reopened = Livewire::test(EventForm::class, ['event' => $event]);

    $reopened->assertSet('existingCoverImage', $event->cover_image)
        ->assertSet('existingFilePath', $event->file_path);
});

test('stores the cover and the attachment under a random name with the real extension, never the name the client sent', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();
    $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

    // Um GIF verdadeiro chamado "capa.html" passa na regra de imagem (que olha o conteúdo);
    // se fosse gravado com o nome enviado, o servidor o entregaria como página HTML.
    Livewire::test(EventForm::class)
        ->set('title', 'Nome Enviado Pelo Cliente')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->set('coverImage', UploadedFile::fake()->createWithContent('capa.html', $gif)->mimeType('image/gif'))
        ->set('file', UploadedFile::fake()->create('programacao.pdf', 50))
        ->call('save')
        ->assertHasNoErrors();

    $event = Event::where('title', 'Nome Enviado Pelo Cliente')->firstOrFail();

    expect($event->cover_image)->toEndWith('.gif')->not->toContain('capa')
        ->and($event->file_path)->toEndWith('.pdf')->not->toContain('programacao');
    Storage::disk('public')->assertExists([$event->cover_image, $event->file_path]);
});

test('choosing a cover image that cannot be previewed does not break the form and shows the validation message', function (string $name, string $mime) {
    actingAsRole('Administrador');

    Livewire::test(EventForm::class)
        ->set('coverImage', UploadedFile::fake()->create($name, 10, $mime))
        ->assertHasErrors(['coverImage'])
        ->assertSet('coverImage', null)
        ->assertSee('O campo imagem de capa');
})->with([
    'heic photo' => ['capa.heic', 'image/heic'],
    'avif image' => ['capa.avif', 'image/avif'],
    'pdf document' => ['capa.pdf', 'application/pdf'],
    'html page' => ['capa.html', 'text/html'],
    'svg image' => ['capa.svg', 'image/svg+xml'],
]);

test('a cover image refused when it is chosen is discarded, so saving the event afterwards stores no cover', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventForm::class)
        ->set('coverImage', UploadedFile::fake()->create('capa.heic', 10, 'image/heic'))
        ->set('title', 'Evento Sem Capa')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Event::where('title', 'Evento Sem Capa')->value('cover_image'))->toBeNull();
});

test('previews a valid cover image as soon as it is chosen', function () {
    actingAsRole('Administrador');

    Livewire::test(EventForm::class)
        ->set('coverImage', UploadedFile::fake()->image('capa.jpg', 800, 400))
        ->assertHasNoErrors()
        ->assertSee('Pré-visualização');
});

test('forbids choosing a cover image without the permission to save the event', function () {
    actingAsRole('Defensor');

    Livewire::test(EventForm::class)
        ->set('coverImage', UploadedFile::fake()->image('capa.jpg', 800, 400))
        ->assertForbidden();
});

test('names the fields of the event form in Portuguese in the validation messages', function () {
    actingAsRole('Administrador');

    Livewire::test(EventForm::class)
        ->call('save')
        ->assertSee('O campo título é obrigatório.')
        ->assertSee('O campo data de início é obrigatório.')
        ->assertSee('O campo categoria é obrigatório.');
});

test('shows the validation message of a refused attachment under the field even though its file name is displayed', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventForm::class)
        ->set('title', 'Anexo Proibido')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->set('file', UploadedFile::fake()->create('instalador.exe', 10, 'application/x-msdownload'))
        ->call('save')
        ->assertHasErrors(['file'])
        ->assertSee('O campo arquivo anexo');
});
