<?php

use App\Livewire\Admin\Photos\PhotoAlbumForm;
use App\Livewire\Admin\Photos\PhotoAlbumIndex;
use App\Models\Article;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Autentica um usuário de um papel personalizado que só enxerga as Fotos
 * (photos.view): sem criar, editar, publicar nem excluir.
 */
function actingAsPhotoViewer(): User
{
    test()->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Leitor de Fotos', 'guard_name' => 'web']);
    $role->givePermissionTo('photos.view');
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

/**
 * Grava no disco "public" (fake) um arquivo para cada caminho informado.
 *
 * @param  array<int, string>  $paths
 */
function putFakePhotoFiles(array $paths): void
{
    foreach ($paths as $path) {
        Storage::disk('public')->put($path, 'conteúdo');
    }
}

test('an Administrador can view the photo albums management page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.photos.index'))->assertStatus(200);
});

test('editing an album loads its existing photos into the form', function () {
    // "Editar" é clicado de dentro do island da tabela — o modal/form
    // precisa estar dentro do mesmo island (ver photo-album-index.blade.php)
    // pra receber o álbum certo; fora dele, ficava sempre vazio/com os
    // dados do carregamento inicial da página.
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create(['title' => 'Álbum Original']);
    Photo::factory()->for($album, 'album')->create(['caption' => 'Legenda Exclusiva Um']);

    Livewire::test(PhotoAlbumIndex::class)
        ->call('edit', $album->id)
        ->assertSee('Legenda Exclusiva Um');
});

test('switching from editing one album to another shows the new album\'s photos, not the previous one\'s', function () {
    actingAsRole('Administrador');
    $first = PhotoAlbum::factory()->create(['title' => 'Primeiro Álbum']);
    Photo::factory()->for($first, 'album')->create(['caption' => 'Legenda do Primeiro']);
    $second = PhotoAlbum::factory()->create(['title' => 'Segundo Álbum']);
    Photo::factory()->for($second, 'album')->create(['caption' => 'Legenda do Segundo']);

    Livewire::test(PhotoAlbumIndex::class)
        ->call('edit', $first->id)
        ->assertSee('Legenda do Primeiro')
        ->assertDontSee('Legenda do Segundo')
        ->call('edit', $second->id)
        ->assertSee('Legenda do Segundo')
        ->assertDontSee('Legenda do Primeiro');
});

test('viewing an album opens the gallery modal with all of its photos', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create(['title' => 'Álbum com Fotos']);
    Photo::factory()->for($album, 'album')->create(['caption' => 'Foto da Galeria']);

    Livewire::test(PhotoAlbumIndex::class)
        ->call('view', $album->id)
        ->assertSee('Foto da Galeria');
});

test('creating an album with photos stores each photo and sets the first as the cover', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', 'Confraternização 2026')
        ->set('newPhotos', [
            UploadedFile::fake()->image('foto1.jpg'),
            UploadedFile::fake()->image('foto2.jpg'),
        ])
        ->call('save')
        ->assertHasNoErrors();

    $album = PhotoAlbum::where('title', 'Confraternização 2026')->first();
    expect($album)->not->toBeNull()
        ->and($album->photos)->toHaveCount(2)
        ->and($album->cover_image_path)->not->toBeNull();
});

test('removing a pending photo before saving excludes it from the album', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', 'Removendo Antes de Salvar')
        ->set('newPhotos', [
            UploadedFile::fake()->image('foto1.jpg'),
            UploadedFile::fake()->image('foto2.jpg'),
            UploadedFile::fake()->image('foto3.jpg'),
        ])
        ->call('removeNewPhoto', 1)
        ->call('save')
        ->assertHasNoErrors();

    $album = PhotoAlbum::where('title', 'Removendo Antes de Salvar')->first();
    expect($album->photos)->toHaveCount(2);
});

test('creating an album without a title is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', '')
        ->call('save')
        ->assertHasErrors(['title']);

    $this->assertDatabaseCount('photo_albums', 0);
});

test('removing a photo from an album deletes it', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->for($album, 'album')->create();

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->call('removePhoto', $photo->id)
        ->assertHasNoErrors();

    expect(Photo::find($photo->id))->toBeNull();
});

test('removing selected photos deletes all of them at once', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo1 = Photo::factory()->for($album, 'album')->create();
    $photo2 = Photo::factory()->for($album, 'album')->create();
    $keptPhoto = Photo::factory()->for($album, 'album')->create();

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->set('selectedPhotoIds', [$photo1->id, $photo2->id])
        ->call('removeSelectedPhotos')
        ->assertHasNoErrors()
        ->assertSet('selectedPhotoIds', []);

    expect(Photo::find($photo1->id))->toBeNull()
        ->and(Photo::find($photo2->id))->toBeNull()
        ->and(Photo::find($keptPhoto->id))->not->toBeNull();
});

test('deleting the cover photo (alone or in bulk) reassigns the cover to a remaining photo', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $coverPhoto = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/cover.jpg']);
    $otherPhoto = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/other.jpg']);
    $album->update(['cover_image_path' => 'photos/cover.jpg']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->set('selectedPhotoIds', [$coverPhoto->id])
        ->call('removeSelectedPhotos');

    expect($album->refresh()->cover_image_path)->toBe('photos/other.jpg');
});

test('a Defensor cannot remove selected photos from an album', function () {
    actingAsRole('Defensor');
    $album = PhotoAlbum::factory()->create();
    $photo = Photo::factory()->for($album, 'album')->create();

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->set('selectedPhotoIds', [$photo->id])
        ->call('removeSelectedPhotos');

    expect(Photo::find($photo->id))->not->toBeNull();
});

test('toggling select all photos selects then deselects every photo in the album', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $photo1 = Photo::factory()->for($album, 'album')->create();
    $photo2 = Photo::factory()->for($album, 'album')->create();

    $component = Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->call('toggleSelectAllPhotos');

    expect($component->get('selectedPhotoIds'))->toEqualCanonicalizing([$photo1->id, $photo2->id]);

    $component->call('toggleSelectAllPhotos');
    expect($component->get('selectedPhotoIds'))->toBe([]);
});

test('a Defensor cannot delete an album', function () {
    actingAsRole('Defensor');
    $album = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);

    expect(PhotoAlbum::find($album->id))->not->toBeNull();
});

test('an Administrador can delete an album', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);

    expect(PhotoAlbum::find($album->id))->toBeNull();
});

test('bulkPublish publishes only the selected draft albums and leaves others untouched', function () {
    actingAsRole('Administrador');
    $draft1 = PhotoAlbum::factory()->create(['is_published' => false]);
    $draft2 = PhotoAlbum::factory()->create(['is_published' => false]);
    $notSelected = PhotoAlbum::factory()->create(['is_published' => false]);

    Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$draft1->id, $draft2->id])
        ->call('bulkPublish');

    expect($draft1->refresh()->is_published)->toBeTrue()
        ->and($draft2->refresh()->is_published)->toBeTrue()
        ->and($notSelected->refresh()->is_published)->toBeFalse();
});

test('bulkUnpublish unpublishes only the selected published albums', function () {
    actingAsRole('Administrador');
    $published = PhotoAlbum::factory()->create(['is_published' => true]);
    $notSelected = PhotoAlbum::factory()->create(['is_published' => true]);

    Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$published->id])
        ->call('bulkUnpublish');

    expect($published->refresh()->is_published)->toBeFalse()
        ->and($notSelected->refresh()->is_published)->toBeTrue();
});

test('a Defensor cannot bulk publish or bulk unpublish albums', function () {
    actingAsRole('Defensor');
    $draft = PhotoAlbum::factory()->create(['is_published' => false]);
    $published = PhotoAlbum::factory()->create(['is_published' => true]);

    Livewire::test(PhotoAlbumIndex::class)->set('selected', [$draft->id])->call('bulkPublish');
    Livewire::test(PhotoAlbumIndex::class)->set('selected', [$published->id])->call('bulkUnpublish');

    expect($draft->refresh()->is_published)->toBeFalse()
        ->and($published->refresh()->is_published)->toBeTrue();
});

test('bulkDelete removes every selected album and clears the selection', function () {
    actingAsRole('Administrador');
    $album1 = PhotoAlbum::factory()->create();
    $album2 = PhotoAlbum::factory()->create();

    $component = Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$album1->id, $album2->id])
        ->call('bulkDelete');

    expect(PhotoAlbum::find($album1->id))->toBeNull()
        ->and(PhotoAlbum::find($album2->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('a Defensor cannot bulk delete albums', function () {
    actingAsRole('Defensor');
    $album = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)->set('selected', [$album->id])->call('bulkDelete');

    expect(PhotoAlbum::find($album->id))->not->toBeNull();
});

test('toggleSelectAllOnPage selects then deselects every album on the current page', function () {
    actingAsRole('Administrador');
    PhotoAlbum::factory()->count(3)->create();

    $component = Livewire::test(PhotoAlbumIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(3);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('searching filters the photo albums table by title', function () {
    actingAsRole('Administrador');
    PhotoAlbum::factory()->create(['title' => 'Formatura 2026']);
    PhotoAlbum::factory()->create(['title' => 'Outro Assunto']);

    Livewire::test(PhotoAlbumIndex::class)
        ->set('search', 'Formatura')
        ->assertSee('Formatura 2026')
        ->assertDontSee('Outro Assunto');
});

test('deleting an album removes its cover and the file of every photo from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $files = ['photos/capa.jpg', 'photos/foto-1.jpg', 'photos/foto-2.jpg', 'photos/foto-3.jpg'];
    putFakePhotoFiles($files);
    $album = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/capa.jpg']);
    foreach (array_slice($files, 1) as $path) {
        Photo::factory()->for($album, 'album')->create(['image_path' => $path]);
    }

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);

    $this->assertModelMissing($album);
    Storage::disk('public')->assertMissing($files);
});

test('deleting an album keeps the files that another record still references', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/compartilhada.jpg', 'photos/da-capa.jpg', 'photos/so-deste-album.jpg']);
    $album = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/da-capa.jpg']);
    Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/compartilhada.jpg']);
    Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/so-deste-album.jpg']);
    Photo::factory()->create(['image_path' => 'photos/compartilhada.jpg']);
    Article::factory()->create(['featured_image' => 'photos/da-capa.jpg']);

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);

    Storage::disk('public')->assertExists(['photos/compartilhada.jpg', 'photos/da-capa.jpg']);
    Storage::disk('public')->assertMissing('photos/so-deste-album.jpg');
});

test('bulk deleting albums removes the files of the selected albums only', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/a.jpg', 'photos/b.jpg', 'photos/mantida.jpg']);
    $first = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/a.jpg']);
    $second = PhotoAlbum::factory()->create();
    $kept = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/mantida.jpg']);
    Photo::factory()->for($first, 'album')->create(['image_path' => 'photos/a.jpg']);
    Photo::factory()->for($second, 'album')->create(['image_path' => 'photos/b.jpg']);
    Photo::factory()->for($kept, 'album')->create(['image_path' => 'photos/mantida.jpg']);

    Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    Storage::disk('public')->assertMissing(['photos/a.jpg', 'photos/b.jpg']);
    Storage::disk('public')->assertExists('photos/mantida.jpg');
});

test('deleting an album deletes its likes and leaves the likes of other items alone', function () {
    actingAsRole('Administrador');
    $user = User::factory()->create();
    $album = PhotoAlbum::factory()->create();
    $otherAlbum = PhotoAlbum::factory()->create();
    $video = Video::factory()->create();
    foreach ([$album, $otherAlbum, $video] as $likedItem) {
        $likedItem->likedByUsers()->attach($user->id);
    }

    Livewire::test(PhotoAlbumIndex::class)->call('delete', $album->id);

    $this->assertDatabaseMissing('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $album->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $otherAlbum->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'video', 'likeable_id' => $video->id]);
});

test('bulk deleting albums deletes the likes of every deleted album', function () {
    actingAsRole('Administrador');
    $user = User::factory()->create();
    $first = PhotoAlbum::factory()->create();
    $second = PhotoAlbum::factory()->create();
    $kept = PhotoAlbum::factory()->create();
    foreach ([$first, $second, $kept] as $likedAlbum) {
        $likedAlbum->likedByUsers()->attach($user->id);
    }

    Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    $this->assertDatabaseMissing('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $first->id]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $second->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $kept->id]);
});

test('deleting an album takes it off the selection', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $other = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)
        ->set('selected', [$album->id, $other->id])
        ->call('delete', $album->id)
        ->assertSet('selected', [$other->id]);
});

test('deleting the only album on the last page goes back to the previous page instead of showing an empty list', function () {
    actingAsRole('Administrador');
    PhotoAlbum::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Álbum '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'event_date' => now()->subDays($sequence->index)->toDateString(),
        ])
        ->create();
    $lastPageAlbum = PhotoAlbum::where('title', 'Álbum 11')->firstOrFail();

    Livewire::test(PhotoAlbumIndex::class)
        ->call('gotoPage', 2)
        ->assertSee('Álbum 11')
        ->call('delete', $lastPageAlbum->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Álbum 01')
        ->assertDontSee('Nenhum álbum cadastrado ainda.');
});

test('the albums list counts the photos of each album without loading the photos themselves', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    Photo::factory()->count(3)->for($album, 'album')->create();

    DB::enableQueryLog();
    $component = Livewire::test(PhotoAlbumIndex::class);
    $photoRowQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'from "photos" where "photos"."photo_album_id" in'));

    $component->assertSeeHtml('fa-regular fa-image mr-1.5"></i>3');
    expect($photoRowQueries)->toBeEmpty();
});

test('a user who can only view photos sees no create or edit controls', function () {
    actingAsPhotoViewer();
    $album = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)
        ->assertSee($album->title)
        ->assertDontSeeHtml('wire:click="closeForm"')
        ->assertDontSeeHtml('wire:click="edit('.$album->id.')"');
});

test('an Administrador sees the create and edit controls', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();

    Livewire::test(PhotoAlbumIndex::class)
        ->assertSeeHtml('wire:click="closeForm"')
        ->assertSeeHtml('wire:click="edit('.$album->id.')"');
});

test('saving an album without changing anything does not log an update', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create(['title' => 'Sem Mudança', 'description' => null, 'event_date' => '2026-03-05']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])->call('save')->assertHasNoErrors();

    $this->assertDatabaseMissing('activity_logs', ['action' => 'updated']);
});

test('changing only the date of an album logs an update', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create(['event_date' => '2026-03-05']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->set('eventDate', '2026-03-12')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'subject_type' => PhotoAlbum::class, 'subject_id' => $album->id]);
    expect($album->refresh()->event_date->toDateString())->toBe('2026-03-12');
});

test('a user without photo permissions cannot create an album', function () {
    actingAsRole('Defensor');

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', 'Álbum Proibido')
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('photo_albums', ['title' => 'Álbum Proibido']);
});

test('a user without photo permissions cannot even queue photos for upload', function () {
    actingAsRole('Defensor');

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [UploadedFile::fake()->image('foto.jpg')])
        ->assertForbidden();
});

test('removing a photo deletes only that photo\'s file from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/removida.jpg', 'photos/mantida.jpg']);
    $album = PhotoAlbum::factory()->create();
    $removed = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/removida.jpg']);
    Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/mantida.jpg']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])->call('removePhoto', $removed->id);

    Storage::disk('public')->assertMissing('photos/removida.jpg');
    Storage::disk('public')->assertExists('photos/mantida.jpg');
});

test('removing the cover photo deletes its file and moves the cover to the next photo', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/capa.jpg', 'photos/outra.jpg']);
    $album = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/capa.jpg']);
    $cover = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/capa.jpg', 'order' => 1]);
    Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/outra.jpg', 'order' => 2]);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])->call('removePhoto', $cover->id);

    expect($album->refresh()->cover_image_path)->toBe('photos/outra.jpg');
    Storage::disk('public')->assertMissing('photos/capa.jpg');
    Storage::disk('public')->assertExists('photos/outra.jpg');
});

test('removing the selected photos deletes their files and keeps the others', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/a.jpg', 'photos/b.jpg', 'photos/mantida.jpg']);
    $album = PhotoAlbum::factory()->create();
    $first = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/a.jpg']);
    $second = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/b.jpg']);
    Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/mantida.jpg']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->set('selectedPhotoIds', [$first->id, $second->id])
        ->call('removeSelectedPhotos');

    Storage::disk('public')->assertMissing(['photos/a.jpg', 'photos/b.jpg']);
    Storage::disk('public')->assertExists('photos/mantida.jpg');
});

test('removing a photo keeps its file when another photo still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/compartilhada.jpg']);
    $album = PhotoAlbum::factory()->create();
    $removed = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/compartilhada.jpg']);
    $other = Photo::factory()->create(['image_path' => 'photos/compartilhada.jpg']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])->call('removePhoto', $removed->id);

    $this->assertModelMissing($removed);
    $this->assertModelExists($other);
    Storage::disk('public')->assertExists('photos/compartilhada.jpg');
});

test('removing a photo only touches the photos of the album being edited', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putFakePhotoFiles(['photos/de-outro-album.jpg']);
    $album = PhotoAlbum::factory()->create();
    $otherAlbumPhoto = Photo::factory()->create(['image_path' => 'photos/de-outro-album.jpg']);

    Livewire::test(PhotoAlbumForm::class, ['album' => $album])->call('removePhoto', $otherAlbumPhoto->id);

    $this->assertModelExists($otherAlbumPhoto);
    Storage::disk('public')->assertExists('photos/de-outro-album.jpg');
});

test('removing photos tells the admin how many were removed', function () {
    actingAsRole('Administrador');
    $album = PhotoAlbum::factory()->create();
    $first = Photo::factory()->for($album, 'album')->create();
    $second = Photo::factory()->for($album, 'album')->create();
    $third = Photo::factory()->for($album, 'album')->create();

    $component = Livewire::test(PhotoAlbumForm::class, ['album' => $album])
        ->call('removePhoto', $first->id)
        ->assertDispatched('toast', title: 'Álbum de Fotos', message: 'Foto removida com sucesso.', variant: 'danger');
    $this->assertDatabaseMissing('photos', ['id' => $first->id]);
    $this->assertDatabaseCount('photos', 2);

    $component
        ->set('selectedPhotoIds', [$second->id, $third->id])
        ->call('removeSelectedPhotos')
        ->assertDispatched('toast', title: 'Álbum de Fotos', message: '2 fotos removidas com sucesso.', variant: 'danger');
    $this->assertDatabaseCount('photos', 0);
});

test('uploading something that is not an accepted image drops it and explains why, instead of breaking the preview', function () {
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [
            UploadedFile::fake()->image('boa.jpg'),
            UploadedFile::fake()->create('contrato.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('desenho.svg', 10, 'image/svg+xml'),
        ])
        ->assertCount('newPhotos', 1)
        ->assertHasErrors('newPhotos')
        ->assertSee('2 arquivo(s) ignorado(s)');
});

test('uploading a photo above 4 MB drops it', function () {
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [UploadedFile::fake()->image('grande.jpg')->size(5000)])
        ->assertCount('newPhotos', 0)
        ->assertHasErrors('newPhotos');
});

test('only jpg, png, gif and webp photos are accepted', function (string $fileName, bool $accepted) {
    actingAsRole('Administrador');

    $component = Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [UploadedFile::fake()->image($fileName)])
        ->assertCount('newPhotos', $accepted ? 1 : 0);

    $accepted ? $component->assertHasNoErrors() : $component->assertHasErrors('newPhotos');
})->with([
    'jpg' => ['foto.jpg', true],
    'jpeg' => ['foto.jpeg', true],
    'png' => ['foto.png', true],
    'gif' => ['foto.gif', true],
    'webp' => ['foto.webp', true],
    'bmp' => ['foto.bmp', false],
]);

test('only the first 50 photos of an upload are kept', function () {
    actingAsRole('Administrador');
    $photos = array_map(fn (int $number) => UploadedFile::fake()->image("foto-{$number}.jpg"), range(1, 51));

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', $photos)
        ->assertCount('newPhotos', 50)
        ->assertHasErrors('newPhotos')
        ->assertSee('Limite de 50 fotos por vez');
});

test('a valid upload is stored on the public disk when the album is saved', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('title', 'Álbum com Arquivos')
        ->set('newPhotos', [UploadedFile::fake()->image('foto.jpg')])
        ->call('save')
        ->assertHasNoErrors();

    $path = PhotoAlbum::where('title', 'Álbum com Arquivos')->firstOrFail()->photos()->value('image_path');
    Storage::disk('public')->assertExists($path);
});
