<?php

use App\Livewire\Admin\Videos\VideoForm;
use App\Livewire\Admin\Videos\VideoIndex;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\AclSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Autentica um usuário de um papel personalizado que só enxerga os Vídeos
 * (videos.view): sem criar, editar, publicar nem excluir.
 */
function actingAsVideoViewer(): User
{
    test()->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Leitor de Vídeos', 'guard_name' => 'web']);
    $role->givePermissionTo('videos.view');
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

test('an Administrador can view the videos management page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.videos.index'))->assertStatus(200);
});

test('creating a video saves it with the given url', function () {
    actingAsRole('Administrador');

    Livewire::test(VideoForm::class)
        ->set('title', 'Boas Práticas 2026')
        ->set('url', 'https://www.youtube.com/watch?v=abc123')
        ->call('save')
        ->assertHasNoErrors();

    $video = Video::where('title', 'Boas Práticas 2026')->first();
    expect($video)->not->toBeNull()
        ->and($video->url)->toBe('https://www.youtube.com/watch?v=abc123');
});

test('creating a video with an invalid url is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(VideoForm::class)
        ->set('title', 'Vídeo Inválido')
        ->set('url', 'not-a-url')
        ->call('save')
        ->assertHasErrors(['url']);

    expect(Video::where('title', 'Vídeo Inválido')->exists())->toBeFalse();
});

test('a Defensor cannot publish a video', function () {
    actingAsRole('Defensor');
    $video = Video::factory()->create(['is_published' => false]);

    Livewire::test(VideoIndex::class)->call('togglePublish', $video->id);

    expect($video->refresh()->is_published)->toBeFalse();
});

test('an Administrador can delete a video', function () {
    actingAsRole('Administrador');
    $video = Video::factory()->create();

    Livewire::test(VideoIndex::class)->call('delete', $video->id);

    expect(Video::find($video->id))->toBeNull();
});

test('bulkPublish publishes only the selected draft videos and leaves others untouched', function () {
    actingAsRole('Administrador');
    $draft1 = Video::factory()->create(['is_published' => false]);
    $draft2 = Video::factory()->create(['is_published' => false]);
    $notSelected = Video::factory()->create(['is_published' => false]);

    Livewire::test(VideoIndex::class)
        ->set('selected', [$draft1->id, $draft2->id])
        ->call('bulkPublish');

    expect($draft1->refresh()->is_published)->toBeTrue()
        ->and($draft2->refresh()->is_published)->toBeTrue()
        ->and($notSelected->refresh()->is_published)->toBeFalse();
});

test('bulkUnpublish unpublishes only the selected published videos', function () {
    actingAsRole('Administrador');
    $published = Video::factory()->create(['is_published' => true]);
    $notSelected = Video::factory()->create(['is_published' => true]);

    Livewire::test(VideoIndex::class)
        ->set('selected', [$published->id])
        ->call('bulkUnpublish');

    expect($published->refresh()->is_published)->toBeFalse()
        ->and($notSelected->refresh()->is_published)->toBeTrue();
});

test('a Defensor cannot bulk publish or bulk unpublish videos', function () {
    actingAsRole('Defensor');
    $draft = Video::factory()->create(['is_published' => false]);
    $published = Video::factory()->create(['is_published' => true]);

    Livewire::test(VideoIndex::class)->set('selected', [$draft->id])->call('bulkPublish');
    Livewire::test(VideoIndex::class)->set('selected', [$published->id])->call('bulkUnpublish');

    expect($draft->refresh()->is_published)->toBeFalse()
        ->and($published->refresh()->is_published)->toBeTrue();
});

test('bulkDelete removes every selected video and clears the selection', function () {
    actingAsRole('Administrador');
    $video1 = Video::factory()->create();
    $video2 = Video::factory()->create();

    $component = Livewire::test(VideoIndex::class)
        ->set('selected', [$video1->id, $video2->id])
        ->call('bulkDelete');

    expect(Video::find($video1->id))->toBeNull()
        ->and(Video::find($video2->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('a Defensor cannot bulk delete videos', function () {
    actingAsRole('Defensor');
    $video = Video::factory()->create();

    Livewire::test(VideoIndex::class)->set('selected', [$video->id])->call('bulkDelete');

    expect(Video::find($video->id))->not->toBeNull();
});

test('toggleSelectAllOnPage selects then deselects every video on the current page', function () {
    actingAsRole('Administrador');
    Video::factory()->count(3)->create();

    $component = Livewire::test(VideoIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(3);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('searching filters the videos table by title', function () {
    actingAsRole('Administrador');
    Video::factory()->create(['title' => 'Tutorial do Sistema']);
    Video::factory()->create(['title' => 'Outro Assunto']);

    Livewire::test(VideoIndex::class)
        ->set('search', 'Tutorial')
        ->assertSee('Tutorial do Sistema')
        ->assertDontSee('Outro Assunto');
});

test('filtering by status shows only published or only draft videos', function () {
    actingAsRole('Administrador');
    Video::factory()->create(['title' => 'Vídeo Publicado', 'is_published' => true]);
    Video::factory()->create(['title' => 'Vídeo Rascunho', 'is_published' => false]);

    Livewire::test(VideoIndex::class)
        ->set('status', 'published')
        ->assertSee('Vídeo Publicado')
        ->assertDontSee('Vídeo Rascunho')
        ->set('status', 'draft')
        ->assertSee('Vídeo Rascunho')
        ->assertDontSee('Vídeo Publicado')
        ->set('status', 'all')
        ->assertSee('Vídeo Publicado')
        ->assertSee('Vídeo Rascunho');
});

test('deleting a video deletes its likes and leaves the likes of other items alone', function () {
    actingAsRole('Administrador');
    $user = User::factory()->create();
    $video = Video::factory()->create();
    $otherVideo = Video::factory()->create();
    $album = PhotoAlbum::factory()->create();
    foreach ([$video, $otherVideo, $album] as $likedItem) {
        $likedItem->likedByUsers()->attach($user->id);
    }

    Livewire::test(VideoIndex::class)->call('delete', $video->id);

    $this->assertDatabaseMissing('likes', ['likeable_type' => 'video', 'likeable_id' => $video->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'video', 'likeable_id' => $otherVideo->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'photo_album', 'likeable_id' => $album->id]);
});

test('bulk deleting videos deletes the likes of every deleted video', function () {
    actingAsRole('Administrador');
    $user = User::factory()->create();
    $first = Video::factory()->create();
    $second = Video::factory()->create();
    $kept = Video::factory()->create();
    foreach ([$first, $second, $kept] as $likedVideo) {
        $likedVideo->likedByUsers()->attach($user->id);
    }

    Livewire::test(VideoIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    $this->assertDatabaseMissing('likes', ['likeable_type' => 'video', 'likeable_id' => $first->id]);
    $this->assertDatabaseMissing('likes', ['likeable_type' => 'video', 'likeable_id' => $second->id]);
    $this->assertDatabaseHas('likes', ['likeable_type' => 'video', 'likeable_id' => $kept->id]);
});

test('deleting a video removes its uploaded thumbnail unless another video still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    Storage::disk('public')->put('videos/capa-propria.jpg', 'conteúdo');
    Storage::disk('public')->put('videos/capa-compartilhada.jpg', 'conteúdo');
    $video = Video::factory()->create(['thumbnail_path' => 'videos/capa-propria.jpg']);
    $sharing = Video::factory()->create(['thumbnail_path' => 'videos/capa-compartilhada.jpg']);
    Video::factory()->create(['thumbnail_path' => 'videos/capa-compartilhada.jpg']);

    Livewire::test(VideoIndex::class)
        ->call('delete', $video->id)
        ->call('delete', $sharing->id);

    Storage::disk('public')->assertMissing('videos/capa-propria.jpg');
    Storage::disk('public')->assertExists('videos/capa-compartilhada.jpg');
});

test('bulk deleting videos removes their uploaded thumbnails', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    Storage::disk('public')->put('videos/capa-1.jpg', 'conteúdo');
    Storage::disk('public')->put('videos/capa-2.jpg', 'conteúdo');
    $first = Video::factory()->create(['thumbnail_path' => 'videos/capa-1.jpg']);
    $second = Video::factory()->create(['thumbnail_path' => 'videos/capa-2.jpg']);

    Livewire::test(VideoIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    Storage::disk('public')->assertMissing(['videos/capa-1.jpg', 'videos/capa-2.jpg']);
});

test('deleting a video takes it off the selection', function () {
    actingAsRole('Administrador');
    $video = Video::factory()->create();
    $other = Video::factory()->create();

    Livewire::test(VideoIndex::class)
        ->set('selected', [$video->id, $other->id])
        ->call('delete', $video->id)
        ->assertSet('selected', [$other->id]);
});

test('deleting the only video on the last page goes back to the previous page instead of showing an empty list', function () {
    actingAsRole('Administrador');
    Video::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Vídeo '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes($sequence->index),
        ])
        ->create();
    $lastPageVideo = Video::where('title', 'Vídeo 11')->firstOrFail();

    Livewire::test(VideoIndex::class)
        ->call('gotoPage', 2)
        ->assertSee('Vídeo 11')
        ->call('delete', $lastPageVideo->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Vídeo 01')
        ->assertDontSee('Nenhum vídeo cadastrado ainda.');
});

test('a user who can only view videos sees no create or edit controls', function () {
    actingAsVideoViewer();
    $video = Video::factory()->create();

    Livewire::test(VideoIndex::class)
        ->assertSee($video->title)
        ->assertDontSeeHtml('wire:click="closeForm"')
        ->assertDontSeeHtml('wire:click="edit('.$video->id.')"');
});

test('an Administrador sees the create and edit controls', function () {
    actingAsRole('Administrador');
    $video = Video::factory()->create();

    Livewire::test(VideoIndex::class)
        ->assertSeeHtml('wire:click="closeForm"')
        ->assertSeeHtml('wire:click="edit('.$video->id.')"');
});

test('a user without video permissions cannot create a video', function () {
    actingAsRole('Defensor');

    Livewire::test(VideoForm::class)
        ->set('title', 'Vídeo Proibido')
        ->set('url', 'https://www.youtube.com/watch?v=abc123')
        ->call('save')
        ->assertForbidden();

    $this->assertDatabaseMissing('videos', ['title' => 'Vídeo Proibido']);
});

test('creating a video with a url that is not http or https is rejected', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(VideoForm::class)
        ->set('title', 'Vídeo com Link Perigoso')
        ->set('url', $url)
        ->call('save')
        ->assertHasErrors(['url']);

    $this->assertDatabaseMissing('videos', ['title' => 'Vídeo com Link Perigoso']);
})->with([
    'ftp' => 'ftp://servidor.exemplo.com/video.mp4',
    'file' => 'file://servidor/compartilhado/video.mp4',
    'javascript' => 'javascript:alert(document.cookie)',
    'data' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
]);

test('creating a video accepts an http or https url from any provider', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(VideoForm::class)
        ->set('title', 'Vídeo de Qualquer Origem')
        ->set('url', $url)
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('videos', ['title' => 'Vídeo de Qualquer Origem', 'url' => $url]);
})->with([
    'youtube' => 'https://www.youtube.com/watch?v=abc123',
    'vimeo' => 'https://vimeo.com/123456789',
    'plain http' => 'http://intranet.exemplo.com/videos/treinamento.mp4',
]);
