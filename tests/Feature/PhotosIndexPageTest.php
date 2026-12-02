<?php

use App\Livewire\Site\Photos\PhotosIndex;
use App\Models\PhotoAlbum;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('a published photo album is listed on the public media page', function () {
    $user = User::factory()->create();
    $album = PhotoAlbum::factory()->create(['title' => 'Álbum Publicado', 'is_published' => true]);
    PhotoAlbum::factory()->create(['title' => 'Álbum Rascunho', 'is_published' => false]);

    $response = $this->actingAs($user)->get(route('photos.index'));

    $response->assertSee('Álbum Publicado')->assertDontSee('Álbum Rascunho');
});

test('a guest is redirected to login from the media index page', function () {
    $this->get(route('photos.index'))->assertRedirect(route('login'));
});

test('liking a photo album from the index page updates the like count', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $album = PhotoAlbum::factory()->create(['is_published' => true]);

    Livewire::test(PhotosIndex::class)->call('toggleAlbumLike', $album->id);

    expect($album->refresh()->isLikedBy($user))->toBeTrue();
});

test('toggling the album like twice removes it again', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $album = PhotoAlbum::factory()->create(['is_published' => true]);

    Livewire::test(PhotosIndex::class)
        ->call('toggleAlbumLike', $album->id)
        ->call('toggleAlbumLike', $album->id);

    expect($album->refresh()->isLikedBy($user))->toBeFalse();
});

test('a published video is listed on the public media page', function () {
    $user = User::factory()->create();
    Video::factory()->create(['title' => 'Vídeo Publicado', 'is_published' => true]);
    Video::factory()->create(['title' => 'Vídeo Rascunho', 'is_published' => false]);

    $response = $this->actingAs($user)->get(route('photos.index'));

    $response->assertSee('Vídeo Publicado')->assertDontSee('Vídeo Rascunho');
});

test('liking a video from the index page updates the like count', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $video = Video::factory()->create(['is_published' => true]);

    Livewire::test(PhotosIndex::class)->call('toggleVideoLike', $video->id);

    expect($video->refresh()->isLikedBy($user))->toBeTrue();
});

test('toggling the video like twice removes it again', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $video = Video::factory()->create(['is_published' => true]);

    Livewire::test(PhotosIndex::class)
        ->call('toggleVideoLike', $video->id)
        ->call('toggleVideoLike', $video->id);

    expect($video->refresh()->isLikedBy($user))->toBeFalse();
});

test('liking an unpublished album or video via the media page is rejected', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $draftAlbum = PhotoAlbum::factory()->create(['is_published' => false]);
    $draftVideo = Video::factory()->create(['is_published' => false]);

    Livewire::test(PhotosIndex::class)->call('toggleAlbumLike', $draftAlbum->id)->assertStatus(404);
    Livewire::test(PhotosIndex::class)->call('toggleVideoLike', $draftVideo->id)->assertStatus(404);

    expect($draftAlbum->isLikedBy($user))->toBeFalse()
        ->and($draftVideo->isLikedBy($user))->toBeFalse();
});

test('opening a video from the index page increments its views count', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $video = Video::factory()->create(['is_published' => true, 'views_count' => 0]);

    Livewire::test(PhotosIndex::class)->call('incrementVideoViews', $video->id);

    expect($video->refresh()->views_count)->toBe(1);
});

test('opening an unpublished video from the media page is rejected and does not count a view', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $draft = Video::factory()->create(['is_published' => false, 'views_count' => 0]);

    Livewire::test(PhotosIndex::class)->call('incrementVideoViews', $draft->id)->assertNotFound();

    expect($draft->refresh()->views_count)->toBe(0);
});

test('the media page fills the heart only on the albums and videos the user liked', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $this->actingAs($user);
    $likedAlbum = PhotoAlbum::factory()->create();
    $albumLikedByOthers = PhotoAlbum::factory()->create();
    $likedVideo = Video::factory()->create();
    $videoLikedByOthers = Video::factory()->create();
    $likedAlbum->likedByUsers()->attach($user->id);
    $albumLikedByOthers->likedByUsers()->attach($otherUser->id);
    $likedVideo->likedByUsers()->attach($user->id);
    $videoLikedByOthers->likedByUsers()->attach($otherUser->id);

    $html = Livewire::test(PhotosIndex::class)->html();

    expect(substr_count($html, 'fa-solid fa-heart'))->toBe(2)
        ->and(substr_count($html, 'fa-regular fa-heart'))->toBe(2);
});

test('the media page checks the likes of the user without a query for each card', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $countQueriesToRenderPage = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(PhotosIndex::class);

        return count(DB::getQueryLog());
    };
    PhotoAlbum::factory()->count(2)->create();
    Video::factory()->count(2)->create();
    $queriesWithFewCards = $countQueriesToRenderPage();
    PhotoAlbum::factory()->count(4)->create();
    Video::factory()->count(4)->create();

    $queriesWithManyCards = $countQueriesToRenderPage();

    expect($queriesWithManyCards)->toBe($queriesWithFewCards);
});

test('a video whose stored url is not http or https never reaches the player on the media page', function () {
    $user = User::factory()->create();
    Video::factory()->create(['title' => 'Vídeo Adulterado', 'url' => 'javascript:alert(document.cookie)']);

    $this->actingAs($user)
        ->get(route('photos.index'))
        ->assertSee('Vídeo Adulterado')
        ->assertDontSee('javascript:alert', false);
});

test('the media page escapes the titles and descriptions of albums and videos', function () {
    $user = User::factory()->create();
    PhotoAlbum::factory()->create(['title' => "<script>alert('album')</script>", 'description' => "<script>alert('descricao')</script>"]);
    Video::factory()->create(['title' => "<script>alert('video')</script>"]);

    $this->actingAs($user)
        ->get(route('photos.index'))
        ->assertSee("<script>alert('album')</script>")
        ->assertSee("<script>alert('descricao')</script>")
        ->assertSee("<script>alert('video')</script>")
        ->assertDontSee("<script>alert('album')</script>", false)
        ->assertDontSee("<script>alert('descricao')</script>", false)
        ->assertDontSee("<script>alert('video')</script>", false);
});

test('the old /videos url redirects to the media page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/videos')->assertRedirect('/fotos');
});
