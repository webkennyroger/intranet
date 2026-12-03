<?php

use App\Livewire\Admin\Birthdays\BirthdayBannerForm;
use App\Models\BirthdayBanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * O formulário de banners de Aniversariantes confere a permissão no servidor
 * ao salvar: criar exige `birthday-banners.create` e editar, `birthday-banners.update`.
 * O papel Defensor não tem nenhuma das duas.
 */

test('criar um banner sem permissão dá 403', function () {
    Storage::fake('public');
    actingAsRole('Defensor');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '3')
        ->set('image', UploadedFile::fake()->image('banner.png'))
        ->call('save')
        ->assertForbidden();

    expect(BirthdayBanner::count())->toBe(0);
});

test('editar um banner sem permissão dá 403', function () {
    Storage::fake('public');
    actingAsRole('Defensor');
    $banner = BirthdayBanner::factory()->create(['month' => 5]);

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('month', '6')
        ->call('save')
        ->assertForbidden();

    expect($banner->refresh()->month)->toBe(5);
});

test('quem tem a permissão cria e edita o banner', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '3')
        ->set('image', UploadedFile::fake()->image('banner.png'))
        ->call('save')
        ->assertHasNoErrors();

    $banner = BirthdayBanner::firstOrFail();

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('month', '4')
        ->call('save')
        ->assertHasNoErrors();

    expect($banner->refresh()->month)->toBe(4);
});
