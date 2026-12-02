<?php

use App\Livewire\Admin\Birthdays\BirthdayBannerForm;
use App\Livewire\Admin\Birthdays\BirthdayBannerIndex;
use App\Models\BirthdayBanner;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Usuário de um papel personalizado que recebe só as permissões informadas.
 *
 * @param  array<int, string>  $permissions
 */
function userAllowedOnBirthdayBanners(array $permissions): User
{
    test()->seed(AclSeeder::class);

    $role = Role::create(['name' => 'Editor de banners de teste', 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('the management page always lists all 12 months, even with no banners cadastrados', function () {
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerIndex::class)
        ->assertSee('Janeiro')
        ->assertSee('Dezembro')
        ->assertSeeHtml('Sem banner');
});

test('createForMonth prefills the form with that month without creating anything', function () {
    actingAsRole('Administrador');

    $component = Livewire::test(BirthdayBannerIndex::class)->call('createForMonth', 7);

    expect($component->get('prefillMonth'))->toBe(7)
        ->and($component->get('editingBannerId'))->toBeNull();

    Livewire::test(BirthdayBannerForm::class, ['prefillMonth' => 7])
        ->assertSet('month', '7');

    expect(BirthdayBanner::count())->toBe(0);
});

test('an Administrador can view the birthday banners management page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.birthday-banners.index'))->assertStatus(200);
});

test('creating a birthday banner stores the month and the uploaded image', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $image = UploadedFile::fake()->image('outubro.jpg');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '10')
        ->set('image', $image)
        ->call('save')
        ->assertHasNoErrors();

    $banner = BirthdayBanner::where('month', 10)->first();
    expect($banner)->not->toBeNull()
        ->and($banner->is_published)->toBeTrue();
    Storage::disk('public')->assertExists($banner->image_path);
});

test('creating a birthday banner without an image is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '5')
        ->call('save')
        ->assertHasErrors(['image']);

    expect(BirthdayBanner::where('month', 5)->exists())->toBeFalse();
});

test('creating a birthday banner with a month outside 1-12 is rejected', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '13')
        ->set('image', UploadedFile::fake()->image('invalido.jpg'))
        ->call('save')
        ->assertHasErrors(['month']);

    expect(BirthdayBanner::count())->toBe(0);
});

test('creating a second birthday banner for the same month is rejected', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    BirthdayBanner::factory()->create(['month' => 10]);

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '10')
        ->set('image', UploadedFile::fake()->image('duplicado.jpg'))
        ->call('save')
        ->assertHasErrors(['month']);

    expect(BirthdayBanner::where('month', 10)->count())->toBe(1);
});

test('editing a birthday banner without a new image keeps the existing image', function () {
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['month' => 3, 'image_path' => 'birthdays/original.jpg']);

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('month', '4')
        ->call('save')
        ->assertHasNoErrors();

    expect($banner->refresh()->month)->toBe(4)
        ->and($banner->image_path)->toBe('birthdays/original.jpg');
});

test('editing a birthday banner can replace its image', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['month' => 3, 'image_path' => 'birthdays/original.jpg']);
    $newImage = UploadedFile::fake()->image('novo.jpg');

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('image', $newImage)
        ->call('save')
        ->assertHasNoErrors();

    expect($banner->refresh()->image_path)->not->toBe('birthdays/original.jpg');
    Storage::disk('public')->assertExists($banner->image_path);
});

test('an Administrador can publish and unpublish a birthday banner', function () {
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['is_published' => false]);

    Livewire::test(BirthdayBannerIndex::class)->call('togglePublish', $banner->id);
    expect($banner->refresh()->is_published)->toBeTrue();

    Livewire::test(BirthdayBannerIndex::class)->call('togglePublish', $banner->id);
    expect($banner->refresh()->is_published)->toBeFalse();
});

test('a Defensor cannot publish a birthday banner', function () {
    actingAsRole('Defensor');
    $banner = BirthdayBanner::factory()->create(['is_published' => false]);

    Livewire::test(BirthdayBannerIndex::class)->call('togglePublish', $banner->id);

    expect($banner->refresh()->is_published)->toBeFalse();
});

test('an Administrador can delete a birthday banner', function () {
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create();

    Livewire::test(BirthdayBannerIndex::class)->call('delete', $banner->id);

    expect(BirthdayBanner::find($banner->id))->toBeNull();
});

test('a Defensor cannot delete a birthday banner', function () {
    actingAsRole('Defensor');
    $banner = BirthdayBanner::factory()->create();

    Livewire::test(BirthdayBannerIndex::class)->call('delete', $banner->id);

    expect(BirthdayBanner::find($banner->id))->not->toBeNull();
});

test('deleting a banner removes its image file from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/julho.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(BirthdayBannerIndex::class)->call('delete', $banner->id);

    $this->assertModelMissing($banner);
    Storage::disk('public')->assertMissing('birthdays/julho.jpg');
});

test('deleting a banner keeps its image file while another record still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/compartilhado.jpg']);
    Media::factory()->create(['path' => 'birthdays/compartilhado.jpg']);
    Storage::disk('public')->put($banner->image_path, 'fake');

    Livewire::test(BirthdayBannerIndex::class)->call('delete', $banner->id);

    $this->assertModelMissing($banner);
    Storage::disk('public')->assertExists('birthdays/compartilhado.jpg');
});

test('replacing the image of a banner removes the previous file from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/antiga.jpg']);
    Storage::disk('public')->put('birthdays/antiga.jpg', 'antiga');

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('image', UploadedFile::fake()->image('nova.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing('birthdays/antiga.jpg');
    Storage::disk('public')->assertExists($banner->refresh()->image_path);
});

test('replacing the image of a banner keeps the previous file while another record still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/antiga.jpg']);
    Media::factory()->create(['path' => 'birthdays/antiga.jpg']);
    Storage::disk('public')->put('birthdays/antiga.jpg', 'antiga');

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('image', UploadedFile::fake()->image('nova.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists('birthdays/antiga.jpg');
});

test('replacing the image never deletes the file named by the existingImage property the browser sends', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $banner = BirthdayBanner::factory()->create(['image_path' => 'birthdays/antiga.jpg']);
    Storage::disk('public')->put('birthdays/antiga.jpg', 'antiga');
    Storage::disk('public')->put('documents/alheio.pdf', 'de outro módulo, sem registro nenhum');

    Livewire::test(BirthdayBannerForm::class, ['banner' => $banner])
        ->set('existingImage', 'documents/alheio.pdf')
        ->set('image', UploadedFile::fake()->image('nova.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists('documents/alheio.pdf');
    Storage::disk('public')->assertMissing('birthdays/antiga.jpg');
});

test('rejects a banner image that is not a web-friendly jpg, png, gif or webp', function (string $name, string $mime) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '6')
        ->set('image', UploadedFile::fake()->create($name, 10, $mime))
        ->call('save')
        ->assertHasErrors(['image']);

    expect(BirthdayBanner::count())->toBe(0);
})->with([
    'bmp' => ['banner.bmp', 'image/bmp'],
    'heic' => ['banner.heic', 'image/heic'],
    'avif' => ['banner.avif', 'image/avif'],
    'svg' => ['banner.svg', 'image/svg+xml'],
    'html page' => ['banner.html', 'text/html'],
]);

test('names the image field in Portuguese in the missing image error', function () {
    actingAsRole('Administrador');

    Livewire::test(BirthdayBannerForm::class)
        ->set('month', '5')
        ->call('save')
        ->assertSee('O campo imagem é obrigatório.');
});

test('hides the edit and publish actions from a user who cannot update banners', function () {
    $this->actingAs(userAllowedOnBirthdayBanners(['birthday-banners.view', 'birthday-banners.delete']));
    BirthdayBanner::factory()->create();

    Livewire::test(BirthdayBannerIndex::class)
        ->assertSee('Excluir')
        ->assertDontSee('Editar')
        ->assertDontSee('Despublicar');
});

test('shows the edit and publish actions, but not the delete one, to a user who can only update banners', function () {
    $this->actingAs(userAllowedOnBirthdayBanners(['birthday-banners.view', 'birthday-banners.update']));
    BirthdayBanner::factory()->create();

    Livewire::test(BirthdayBannerIndex::class)
        ->assertSee('Editar')
        ->assertSee('Despublicar')
        ->assertDontSee('Excluir');
});
