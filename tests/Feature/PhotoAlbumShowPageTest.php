<?php

use App\Livewire\Site\Photos\PhotoAlbumShow;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\User;
use Livewire\Livewire;

test('a published album page lists its photos', function () {
    $user = User::factory()->create();
    $album = PhotoAlbum::factory()->create(['title' => 'Confraternização 2026']);
    Photo::factory()->for($album, 'album')->create(['caption' => 'Foto do Brinde']);

    $this->actingAs($user)
        ->get(route('photos.show', $album))
        ->assertSee('Confraternização 2026')
        ->assertSee('Foto do Brinde');
});

test('an album page escapes the title, the description and the photo captions', function () {
    $user = User::factory()->create();
    $album = PhotoAlbum::factory()->create(['title' => "<script>alert('titulo')</script>", 'description' => "<script>alert('descricao')</script>"]);
    Photo::factory()->for($album, 'album')->create(['caption' => "<script>alert('legenda')</script>"]);

    $this->actingAs($user)
        ->get(route('photos.show', $album))
        ->assertSee("<script>alert('titulo')</script>")
        ->assertSee("<script>alert('descricao')</script>")
        ->assertSee("<script>alert('legenda')</script>")
        ->assertDontSee("<script>alert('titulo')</script>", false)
        ->assertDontSee("<script>alert('descricao')</script>", false)
        ->assertDontSee("<script>alert('legenda')</script>", false);
});

test('an unpublished album page is not found', function () {
    $user = User::factory()->create();
    $draft = PhotoAlbum::factory()->create(['is_published' => false]);

    $this->actingAs($user)->get(route('photos.show', $draft))->assertNotFound();
});

test('a guest is redirected to login from an album page', function () {
    $album = PhotoAlbum::factory()->create();

    $this->get(route('photos.show', $album))->assertRedirect(route('login'));
});

test('toggling the like on the album page adds and then removes the like', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $album = PhotoAlbum::factory()->create();

    $component = Livewire::test(PhotoAlbumShow::class, ['album' => $album])->call('toggleLike');
    expect($album->isLikedBy($user))->toBeTrue();

    $component->call('toggleLike');
    expect($album->isLikedBy($user))->toBeFalse();
});

test('liking an album that was unpublished after its page opened is rejected', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $album = PhotoAlbum::factory()->create();
    $component = Livewire::test(PhotoAlbumShow::class, ['album' => $album]);

    $album->update(['is_published' => false]);

    $component->call('toggleLike')->assertNotFound();
    expect($album->isLikedBy($user))->toBeFalse();
});
