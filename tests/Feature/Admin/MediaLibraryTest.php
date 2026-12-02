<?php

use App\Livewire\Admin\MediaLibraryIndex;
use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\Category;
use App\Models\Document;
use App\Models\Event;
use App\Models\Media;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Usuário de um papel personalizado que recebe só as permissões informadas (os
 * papéis prontos liberam coisa demais para provar o que cada permissão abre).
 *
 * @param  array<int, string>  $permissions
 */
function userAllowedOnMediaLibrary(array $permissions): User
{
    test()->seed(AclSeeder::class);

    $role = Role::create(['name' => 'Bibliotecário de teste', 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * Um item de cada dono que a Biblioteca lista (arquivo solto, foto, documento,
 * capa de evento, capa de artigo e banner), cada um com o arquivo no disco fake.
 */
function createOneItemOfEveryOwnerType(): void
{
    $paths = [
        Media::factory()->create(['name' => 'solta.jpg', 'path' => 'media/solta.jpg'])->path,
        Photo::factory()->create(['caption' => 'Foto do mutirão', 'image_path' => 'photos/mutirao.jpg'])->image_path,
        Document::factory()->create(['title' => 'Edital de remoção', 'file_path' => 'documents/edital.pdf'])->file_path,
        Event::factory()->create(['title' => 'Posse da diretoria', 'cover_image' => 'events/posse.jpg'])->cover_image,
        Article::factory()->create(['title' => 'Notícia com capa', 'featured_image' => 'articles/capa.jpg'])->featured_image,
        BirthdayBanner::factory()->create(['month' => 5, 'image_path' => 'birthdays/maio.jpg'])->image_path,
    ];

    foreach ($paths as $path) {
        Storage::disk('public')->put($path, 'fake');
    }
}

test('an Administrador can view the media library page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.media.index'))->assertStatus(200);
});

test('the media library aggregates real uploaded files from every source', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $document = Document::factory()->create(['title' => 'Edital 2026']);
    Storage::disk('public')->put($document->file_path, 'fake');

    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id, 'caption' => 'Foto da Confraternização']);
    Storage::disk('public')->put($photo->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->assertSee('Edital 2026')
        ->set('source', 'Galeria')
        ->assertSee('Foto da Confraternização');
});

test('the folder tree always shows both root groups and their real subfolders', function () {
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->assertSee('Fotos')
        ->assertSee('Documentos')
        ->assertSee('Galeria')
        ->assertSee('Conselho Superior');
});

test('the media library aggregates event cover images and attached files', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $event = Event::factory()->create([
        'title' => 'Capacitação Anual',
        'cover_image' => 'events/abc/capa.jpg',
        'file_path' => 'events/abc/programacao.pdf',
    ]);
    Storage::disk('public')->put($event->cover_image, 'fake');
    Storage::disk('public')->put($event->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Eventos')
        ->assertSee('Capacitação Anual');
});

test('article cover images are shown in the media library under their category folder', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $category = Category::factory()->create(['name' => 'Mural']);
    $article = Article::factory()->create(['title' => 'Artigo Com Capa', 'featured_image' => 'articles/capa.jpg']);
    $article->categories()->attach($category);
    Storage::disk('public')->put($article->featured_image, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Mural')
        ->assertSee('Artigo Com Capa');
});

test('an article without any category falls back to the Mural folder', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $article = Article::factory()->create(['title' => 'Artigo Sem Categoria', 'featured_image' => 'articles/capa.jpg']);
    Storage::disk('public')->put($article->featured_image, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Mural')
        ->assertSee('Artigo Sem Categoria');
});

test('birthday banner images are shown in the media library under Aniversariantes', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $banner = BirthdayBanner::factory()->create(['month' => 10, 'image_path' => 'birthdays/banner.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Aniversariantes')
        ->assertSee('Outubro');
});

test('files that no longer exist on disk are skipped silently', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Document::factory()->create(['title' => 'Documento Sem Arquivo No Disco']);

    Livewire::test(MediaLibraryIndex::class)
        ->assertDontSee('Documento Sem Arquivo No Disco');
});

test('filtering by source only shows media from that source', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id, 'caption' => 'Foto Filtrada']);
    Storage::disk('public')->put($photo->image_path, 'fake');

    $document = Document::factory()->create(['title' => 'Documento Filtrado']);
    Storage::disk('public')->put($document->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->assertSee('Documento Filtrado')
        ->assertDontSee('Foto Filtrada');
});

test('searching filters media by name', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    $one = Document::factory()->create(['title' => 'Comunicado Especial']);
    Storage::disk('public')->put($one->file_path, 'fake');

    $two = Document::factory()->create(['title' => 'Outro Assunto']);
    Storage::disk('public')->put($two->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('search', 'Comunicado')
        ->assertSee('Comunicado Especial')
        ->assertDontSee('Outro Assunto');
});

test('uploading without a source selected is rejected', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $file = UploadedFile::fake()->image('solta.jpg');

    Livewire::test(MediaLibraryIndex::class)
        ->set('newMediaFiles', [$file])
        ->assertHasErrors(['newMediaFiles']);

    expect(Media::count())->toBe(0);
});

test('uploading a standalone file with a source selected stores it tagged under that source', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $file = UploadedFile::fake()->image('solta.jpg');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [$file])
        ->assertHasNoErrors()
        ->assertSee('solta.jpg');

    $media = Media::first();
    expect($media)->not->toBeNull()
        ->and($media->name)->toBe('solta.jpg')
        ->and($media->source)->toBe('Documentos');
    Storage::disk('public')->assertExists($media->path);
});

test('uploading several files at once with a source selected stores one media record per file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [
            UploadedFile::fake()->image('solta-1.jpg'),
            UploadedFile::fake()->image('solta-2.jpg'),
        ])
        ->assertHasNoErrors();

    expect(Media::count())->toBe(2)
        ->and(Media::where('name', 'solta-1.jpg')->exists())->toBeTrue()
        ->and(Media::where('name', 'solta-2.jpg')->exists())->toBeTrue();
});

test('deleting a standalone media file removes it from disk and the database', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create();
    Storage::disk('public')->put($media->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteMedia', $media->id);

    expect(Media::find($media->id))->toBeNull();
    Storage::disk('public')->assertMissing($media->path);
});

test('deleting a photo removes it from disk and the database', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id]);
    Storage::disk('public')->put($photo->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deletePhoto', $photo->id);

    expect(Photo::find($photo->id))->toBeNull();
    Storage::disk('public')->assertMissing($photo->image_path);
});

test('deleting the album cover photo reassigns the cover to another photo', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $cover = Photo::factory()->create(['photo_album_id' => $album->id]);
    $other = Photo::factory()->create(['photo_album_id' => $album->id]);
    $album->update(['cover_image_path' => $cover->image_path]);
    Storage::disk('public')->put($cover->image_path, 'fake');
    Storage::disk('public')->put($other->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deletePhoto', $cover->id);

    expect($album->refresh()->cover_image_path)->toBe($other->image_path);
});

test('uploading, deleting or renaming a plain media file without permission is forbidden', function () {
    Storage::fake('public');
    actingAsRole('Defensor');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'articles')
        ->set('newMediaFiles', [UploadedFile::fake()->image('foto.jpg')])
        ->assertForbidden();
    expect(Media::count())->toBe(0);

    $media = Media::factory()->create(['path' => 'media/foto.jpg']);
    Storage::disk('public')->put($media->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteMedia', $media->id)->assertForbidden();
    expect(Media::find($media->id))->not->toBeNull();

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'media')
        ->set('renamingMediaId', $media->id)
        ->set('renamingName', 'Novo nome')
        ->call('renameItem')
        ->assertForbidden();
    expect($media->refresh()->name)->not->toBe('Novo nome');
});

test('deleting a photo without permission is forbidden', function () {
    Storage::fake('public');
    actingAsRole('Defensor');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id]);
    Storage::disk('public')->put($photo->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deletePhoto', $photo->id)->assertForbidden();
});

test('renaming a photo updates its caption', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id, 'caption' => 'Legenda antiga']);
    Storage::disk('public')->put($photo->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'photo')
        ->set('renamingMediaId', $photo->id)
        ->set('renamingName', 'Legenda nova')
        ->call('renameItem');

    expect($photo->refresh()->caption)->toBe('Legenda nova');
});

test('deleting a document from the media library removes it from disk and the database', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create();
    Storage::disk('public')->put($document->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteDocument', $document->id);

    expect(Document::find($document->id))->toBeNull();
    Storage::disk('public')->assertMissing($document->file_path);
});

test('renaming a document updates its title', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['title' => 'Título antigo']);
    Storage::disk('public')->put($document->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'document')
        ->set('renamingMediaId', $document->id)
        ->set('renamingName', 'Título novo')
        ->call('renameItem');

    expect($document->refresh()->title)->toBe('Título novo');
});

test('deleting an event cover image removes only that file, keeping the event and its attachment', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $event = Event::factory()->create([
        'cover_image' => 'events/abc/capa.jpg',
        'file_path' => 'events/abc/programacao.pdf',
    ]);
    Storage::disk('public')->put($event->cover_image, 'fake');
    Storage::disk('public')->put($event->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteEventFile', $event->id, 0);

    $event->refresh();
    expect($event->cover_image)->toBeNull()
        ->and($event->file_path)->toBe('events/abc/programacao.pdf');
    Storage::disk('public')->assertMissing('events/abc/capa.jpg');
    Storage::disk('public')->assertExists('events/abc/programacao.pdf');
});

test('deleting an event attached file removes only that file, keeping the event and its cover image', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $event = Event::factory()->create([
        'cover_image' => 'events/abc/capa.jpg',
        'file_path' => 'events/abc/programacao.pdf',
    ]);
    Storage::disk('public')->put($event->cover_image, 'fake');
    Storage::disk('public')->put($event->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteEventFile', $event->id, 1);

    $event->refresh();
    expect($event->file_path)->toBeNull()
        ->and($event->cover_image)->toBe('events/abc/capa.jpg');
    Storage::disk('public')->assertMissing('events/abc/programacao.pdf');
    Storage::disk('public')->assertExists('events/abc/capa.jpg');
});

test('deleting an event file without permission is forbidden', function () {
    Storage::fake('public');
    actingAsRole('Defensor');
    $event = Event::factory()->create(['cover_image' => 'events/abc/capa.jpg']);
    Storage::disk('public')->put($event->cover_image, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteEventFile', $event->id, 0)->assertForbidden();
});

test('the generic deleteItem dispatcher routes to the right deletion by owner type', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->create(['photo_album_id' => $album->id]);
    Storage::disk('public')->put($photo->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteItem', 'photo', $photo->id);

    expect(Photo::find($photo->id))->toBeNull();
});

test('bulkDelete removes every selected item regardless of owner type and clears the selection', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['path' => 'media/solta.jpg', 'source' => 'Documentos']);
    Storage::disk('public')->put($media->path, 'fake');
    $document = Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put($document->file_path, 'fake');

    $component = Livewire::test(MediaLibraryIndex::class)
        ->set('selected', [
            "media:{$media->id}:",
            "document:{$document->id}:",
        ])
        ->call('bulkDelete');

    expect(Media::find($media->id))->toBeNull()
        ->and(Document::find($document->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('toggleSelectAllOnPage selects then deselects every deletable item on the current page', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media1 = Media::factory()->create(['path' => 'media/um.jpg']);
    $media2 = Media::factory()->create(['path' => 'media/dois.jpg']);
    Storage::disk('public')->put($media1->path, 'fake');
    Storage::disk('public')->put($media2->path, 'fake');

    $component = Livewire::test(MediaLibraryIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(2);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('lists the files while ignoring a document that only has a link', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    Document::factory()->create(['title' => 'Portal de Normas', 'file_path' => null, 'link' => 'https://normas.exemplo.gov.br']);
    $media = Media::factory()->create(['name' => 'ata.pdf', 'path' => 'media/ata.pdf']);
    Storage::disk('public')->put($media->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->assertSee('ata.pdf')
        ->assertDontSee('Portal de Normas');
});

test('deletes and renames other items while a document that only has a link exists', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $linkOnly = Document::factory()->create(['file_path' => null, 'link' => 'https://normas.exemplo.gov.br']);
    $toDelete = Media::factory()->create(['path' => 'media/apagar.jpg']);
    $toRename = Media::factory()->create(['name' => 'antigo.jpg', 'path' => 'media/renomear.jpg']);
    Storage::disk('public')->put($toDelete->path, 'fake');
    Storage::disk('public')->put($toRename->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->call('deleteMedia', $toDelete->id)
        ->set('renamingOwnerType', 'media')
        ->set('renamingMediaId', $toRename->id)
        ->set('renamingName', 'novo.jpg')
        ->call('renameItem')
        ->assertHasNoErrors();

    $this->assertModelMissing($toDelete);
    expect($toRename->refresh()->name)->toBe('novo.jpg');
    $this->assertModelExists($linkOnly);
});

test('deleting the file of a birthday banner from the library deletes the banner and its file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['month' => 10, 'image_path' => 'birthdays/outubro.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->call('deleteItem', 'birthday-banner', $banner->id)
        ->assertDispatched('toast', variant: 'danger');

    $this->assertModelMissing($banner);
    Storage::disk('public')->assertMissing('birthdays/outubro.jpg');
    $this->assertDatabaseHas('activity_logs', ['action' => 'deleted', 'subject_type' => BirthdayBanner::class, 'subject_id' => $banner->id]);
});

test('forbids deleting a birthday banner from the library without the permission to delete banners', function () {
    Storage::fake('public');
    $this->actingAs(userAllowedOnMediaLibrary(['media.view', 'birthday-banners.view', 'birthday-banners.update']));
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/maio.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->call('deleteItem', 'birthday-banner', $banner->id)
        ->assertForbidden();

    $this->assertModelExists($banner);
    Storage::disk('public')->assertExists('birthdays/maio.jpg');
});

test('warns in the confirmations that deleting the file of a birthday banner deletes the whole banner', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['month' => 10, 'image_path' => 'birthdays/outubro.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->assertSeeHtml('Excluir esta imagem exclui o banner de Outubro por completo')
        ->assertDontSeeHtml('@js(')
        ->set('view', 'grid')
        ->assertSeeHtml('Excluir esta imagem exclui o banner de Outubro por completo')
        ->assertDontSeeHtml('@js(')
        ->set('view', 'list')
        ->set('selected', ["birthday-banner:{$banner->id}:"])
        ->assertSeeHtml('Os banners de aniversariantes selecionados')
        ->assertDontSeeHtml('@js(');
});

test('keeps a deleted item\'s file on the disk while another record still uses it', function (string $ownerType, ?int $fieldIndex, Model $owner) {
    Storage::fake('public');
    actingAsRole('Administrador');
    Storage::disk('public')->put('shared/compartilhado.pdf', 'fake');
    PhotoAlbum::factory()->create(['cover_image_path' => 'shared/compartilhado.pdf']);

    Livewire::test(MediaLibraryIndex::class)->call('deleteItem', $ownerType, $owner->id, $fieldIndex);

    Storage::disk('public')->assertExists('shared/compartilhado.pdf');
})->with([
    'standalone file' => ['media', null, fn () => Media::factory()->create(['path' => 'shared/compartilhado.pdf'])],
    'photo' => ['photo', null, fn () => Photo::factory()->create(['image_path' => 'shared/compartilhado.pdf'])],
    'document' => ['document', null, fn () => Document::factory()->create(['file_path' => 'shared/compartilhado.pdf'])],
    'event cover' => ['event', 0, fn () => Event::factory()->create(['cover_image' => 'shared/compartilhado.pdf'])],
    'event attachment' => ['event', 1, fn () => Event::factory()->create(['file_path' => 'shared/compartilhado.pdf'])],
    'article cover' => ['article', null, fn () => Article::factory()->create(['featured_image' => 'shared/compartilhado.pdf'])],
    'birthday banner' => ['birthday-banner', null, fn () => BirthdayBanner::factory()->create(['image_path' => 'shared/compartilhado.pdf'])],
]);

test('deleting an article cover removes only the image, keeping the article', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = Article::factory()->create(['featured_image' => 'articles/capa.jpg']);
    Storage::disk('public')->put($article->featured_image, 'fake');

    Livewire::test(MediaLibraryIndex::class)->call('deleteArticleFile', $article->id);

    expect($article->refresh()->featured_image)->toBeNull();
    Storage::disk('public')->assertMissing('articles/capa.jpg');
});

test('renaming a standalone file changes only its name, never the path stored on the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['name' => 'relatorio.pdf', 'path' => 'media/abc123.pdf']);
    Storage::disk('public')->put($media->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'media')
        ->set('renamingMediaId', $media->id)
        ->set('renamingName', '  Relatório final.PDF ')
        ->call('renameItem')
        ->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'success')
        ->assertDispatched('media-item-renamed', name: 'Relatório final.PDF');

    $media->refresh();
    expect($media->name)->toBe('Relatório final.PDF')
        ->and($media->path)->toBe('media/abc123.pdf');
    Storage::disk('public')->assertExists('media/abc123.pdf');
});

test('renaming to the name an item already has changes nothing and warns instead of reporting success', function (string $ownerType, Model $record, string $currentName) {
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', $ownerType)
        ->set('renamingMediaId', $record->id)
        ->set('renamingName', $currentName)
        ->call('renameItem')
        ->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'warning')
        ->assertNotDispatched('toast', variant: 'success')
        ->assertNotDispatched('media-item-renamed')
        ->assertDispatched('close-modal', 'media-rename');
})->with([
    'standalone file' => ['media', fn () => Media::factory()->create(['name' => 'ata.pdf']), 'ata.pdf'],
    'photo' => ['photo', fn () => Photo::factory()->create(['caption' => 'Foto do mutirão']), 'Foto do mutirão'],
    'document' => ['document', fn () => Document::factory()->create(['title' => 'Edital de remoção']), 'Edital de remoção'],
    'article' => ['article', fn () => Article::factory()->create(['title' => 'Notícia com capa']), 'Notícia com capa'],
]);

test('renaming a photo without a caption to the album title it already shows changes nothing', function () {
    actingAsRole('Administrador');
    $photo = Photo::factory()->for(PhotoAlbum::factory()->create(['title' => 'Confraternização 2026']), 'album')->create(['caption' => null]);

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'photo')
        ->set('renamingMediaId', $photo->id)
        ->set('renamingName', 'Confraternização 2026')
        ->call('renameItem')
        ->assertDispatched('toast', variant: 'warning');

    expect($photo->refresh()->caption)->toBeNull();
});

test('rejects a new file name that changes the extension, has path or reserved characters or no name before the extension', function (string $newName) {
    actingAsRole('Administrador');
    $media = Media::factory()->create(['name' => 'relatorio.pdf', 'path' => 'media/abc123.pdf']);

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'media')
        ->set('renamingMediaId', $media->id)
        ->set('renamingName', $newName)
        ->call('renameItem')
        ->assertHasErrors(['renamingName'])
        ->assertNotDispatched('toast', variant: 'success');

    expect($media->refresh()->name)->toBe('relatorio.pdf');
})->with([
    'another extension' => 'relatorio.exe',
    'no extension' => 'relatorio',
    'only the extension' => '.pdf',
    'forward slash' => 'pasta/relatorio.pdf',
    'backslash' => 'pasta\\relatorio.pdf',
    'path traversal' => '../relatorio.pdf',
    'consecutive dots' => 'relatorio..pdf',
    'colon' => 'relatorio:final.pdf',
    'angle brackets' => '<b>relatorio.pdf',
    'pipe' => 'relatorio|final.pdf',
    'line break' => "relatorio\nfinal.pdf",
]);

test('forbids renaming and deleting without the permission of the module that owns the item', function () {
    Storage::fake('public');
    $this->actingAs(userAllowedOnMediaLibrary(['media.view', 'media.update', 'media.delete']));
    $document = Document::factory()->create(['title' => 'Edital de remoção', 'file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put($document->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('renamingOwnerType', 'document')
        ->set('renamingMediaId', $document->id)
        ->set('renamingName', 'Outro título')
        ->call('renameItem')
        ->assertForbidden();
    Livewire::test(MediaLibraryIndex::class)
        ->call('deleteItem', 'document', $document->id)
        ->assertForbidden();

    expect($document->refresh()->title)->toBe('Edital de remoção');
    Storage::disk('public')->assertExists('documents/edital.pdf');
});

test('shows no rename or delete action to a user who can only view the library', function () {
    Storage::fake('public');
    $this->actingAs(userAllowedOnMediaLibrary(['media.view']));
    createOneItemOfEveryOwnerType();

    Livewire::test(MediaLibraryIndex::class)
        ->assertSee('Maio')
        ->assertDontSeeHtml('openRenameModal(')
        ->assertDontSeeHtml('deleteItem(&#039;');
});

test('shows each rename or delete action only for the items whose module the user may change', function () {
    Storage::fake('public');
    $this->actingAs(userAllowedOnMediaLibrary(['media.view', 'media.delete', 'birthday-banners.delete', 'articles.update']));
    createOneItemOfEveryOwnerType();

    Livewire::test(MediaLibraryIndex::class)
        ->assertSeeHtml('deleteItem(&#039;media&#039;')
        ->assertSeeHtml('deleteItem(&#039;birthday-banner&#039;')
        ->assertSeeHtml('deleteItem(&#039;article&#039;')
        ->assertDontSeeHtml('deleteItem(&#039;photo&#039;')
        ->assertDontSeeHtml('deleteItem(&#039;document&#039;')
        ->assertDontSeeHtml('deleteItem(&#039;event&#039;')
        ->assertSeeHtml('openRenameModal(\'article\'')
        ->assertDontSeeHtml('openRenameModal(\'media\'');
});

test('hides the upload area from a user who cannot create media', function () {
    $this->actingAs(userAllowedOnMediaLibrary(['media.view']));

    Livewire::test(MediaLibraryIndex::class)->assertDontSeeHtml('wire:model="newMediaFiles"');
});

test('searching finds names whatever the capitalization of their accented letters', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['title' => 'Órgão Superior']);
    Storage::disk('public')->put($document->file_path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('search', 'órgão')
        ->assertSee('Órgão Superior');
});

test('rejects an upload that is not an allowed image or document and empties the list', function (string $name, string $mime) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [UploadedFile::fake()->create($name, 10, $mime)])
        ->assertHasErrors(['newMediaFiles.0'])
        ->assertSet('newMediaFiles', []);

    expect(Media::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'html page' => ['pagina.html', 'text/html'],
    'svg image' => ['logo.svg', 'image/svg+xml'],
    'php script' => ['script.php', 'application/x-php'],
    'executable' => ['instalador.exe', 'application/x-msdownload'],
    'pdf whose content is html' => ['falso.pdf', 'text/html'],
    'image whose content is a script' => ['foto.png', 'text/x-php'],
]);

test('accepts an upload of an image or an office document', function (string $name, string $mime) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [UploadedFile::fake()->create($name, 10, $mime)])
        ->assertHasNoErrors();

    $this->assertDatabaseHas('media', ['name' => $name, 'source' => 'Documentos']);
})->with([
    'pdf' => ['ata.pdf', 'application/pdf'],
    'word' => ['oficio.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'excel' => ['planilha.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'powerpoint' => ['slides.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    'legacy word that libmagic reports as CDFV2' => ['antigo.doc', 'application/CDFV2'],
    'legacy excel that libmagic reports as CDFV2' => ['controle.xls', 'application/CDFV2'],
    'csv' => ['dados.csv', 'text/csv'],
    'png' => ['logo.png', 'image/png'],
    'webp' => ['foto.webp', 'image/webp'],
]);

test('rejects an upload larger than 10 MB', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')])
        ->assertHasErrors(['newMediaFiles.0' => 'max']);

    expect(Media::count())->toBe(0);
});

test('accepts an upload of exactly 10 MB', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [UploadedFile::fake()->create('no-limite.pdf', 10240, 'application/pdf')])
        ->assertHasNoErrors();

    $this->assertDatabaseHas('media', ['name' => 'no-limite.pdf']);
});

test('accepts a valid upload right after a rejected one instead of failing again on the old file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->upload('newMediaFiles', [UploadedFile::fake()->create('pagina.html', 10, 'text/html')], isMultiple: true)
        ->assertHasErrors(['newMediaFiles.0'])
        ->upload('newMediaFiles', [UploadedFile::fake()->create('ata.pdf', 10, 'application/pdf')], isMultiple: true)
        ->assertHasNoErrors();

    expect(Media::pluck('name')->all())->toBe(['ata.pdf']);
});

test('names the upload field in Portuguese in the type error', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [UploadedFile::fake()->create('pagina.html', 10, 'text/html')])
        ->assertSee('O campo arquivo deve conter uma das seguintes extensões: jpg, jpeg, png, gif, webp, pdf, doc, docx, xls, xlsx, csv, ppt, pptx.');
});

test('goes back to the last page when the only item of the last page is deleted', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $files = Media::factory()
        ->count(10)
        ->sequence(fn ($sequence) => [
            'name' => 'arquivo-'.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT).'.jpg',
            'path' => 'media/arquivo-'.($sequence->index + 1).'.jpg',
            'created_at' => now()->subMinutes($sequence->index),
        ])
        ->create();
    $files->each(fn (Media $media) => Storage::disk('public')->put($media->path, 'fake'));

    Livewire::test(MediaLibraryIndex::class)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('arquivo-10.jpg')
        ->call('deleteMedia', $files->last()->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('arquivo-01.jpg')
        ->assertDontSee('Nenhum arquivo encontrado.');
});

test('gives every row a distinct wire:key even when a cover appears in more than one category folder', function (string $view) {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = Article::factory()->create(['featured_image' => 'articles/capa.jpg']);
    $article->categories()->attach(Category::factory()->count(2)->create());
    Storage::disk('public')->put($article->featured_image, 'fake');

    $html = Livewire::test(MediaLibraryIndex::class)->set('view', $view)->html();

    preg_match_all('/wire:key="(media-[^"]+)"/', $html, $matches);
    expect($matches[1])->toHaveCount(2)
        ->and(array_unique($matches[1]))->toHaveCount(2);
})->with(['list', 'grid']);
