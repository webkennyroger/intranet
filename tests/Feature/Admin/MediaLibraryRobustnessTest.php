<?php

use App\Livewire\Admin\MediaLibraryIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\Document;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Biblioteca de Mídia: um artigo com várias categorias aparece em várias pastas
 * (mesma imagem), a exclusão em massa tolera item já excluído por outro admin,
 * a pasta do upload é validada e o tamanho dos arquivos fica em cache curto.
 */

/**
 * Artigo com imagem de capa no disco, nas categorias "Mural" e "Notícia".
 */
function articleInTwoFolders(): Article
{
    $article = Article::factory()->create(['title' => 'Boletim', 'featured_image' => 'articles/boletim.jpg']);
    $article->categories()->attach([
        Category::factory()->create(['name' => 'Mural'])->id,
        Category::factory()->create(['name' => 'Notícia'])->id,
    ]);
    Storage::disk('public')->put('articles/boletim.jpg', 'fake');

    return $article;
}

test('an article with two categories gets one selection key per folder', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleInTwoFolders();

    $keys = Livewire::test(MediaLibraryIndex::class)
        ->call('toggleSelectAllOnPage')
        ->get('selected');

    expect($keys)->toHaveCount(2)
        ->and($keys)->toContain("article:{$article->id}::Mural", "article:{$article->id}::Notícia");
});

test('selecting the row of one folder does not select the other copy of the same article', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleInTwoFolders();

    $component = Livewire::test(MediaLibraryIndex::class)->set('selected', ["article:{$article->id}::Mural"]);

    expect(MediaLibraryIndex::bulkDeleteConfirmation($component->get('selected')))->toContain('1 arquivo(s)');
    $component->assertSeeHtml('value="article:'.$article->id.'::Mural"')
        ->assertSeeHtml('value="article:'.$article->id.'::Notícia"');
});

test('bulk deleting both copies of an article image deletes it once', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleInTwoFolders();

    $component = Livewire::test(MediaLibraryIndex::class)
        ->call('toggleSelectAllOnPage')
        ->call('bulkDelete');

    $component->assertSet('selected', [])
        ->assertDispatched('toast', fn (string $name, array $params) => $params['message'] === '1 arquivo(s) excluído(s) com sucesso.' && $params['variant'] === 'danger');
    expect($article->refresh()->featured_image)->toBeNull();
    Storage::disk('public')->assertMissing('articles/boletim.jpg');
});

test('bulk delete skips an item another admin already deleted instead of failing with a 404', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $gone = Media::factory()->create(['path' => 'media/sumiu.jpg']);
    $kept = Media::factory()->create(['path' => 'media/fica.jpg']);
    $document = Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put($gone->path, 'fake');
    Storage::disk('public')->put($kept->path, 'fake');
    Storage::disk('public')->put($document->file_path, 'fake');

    $component = Livewire::test(MediaLibraryIndex::class)
        ->set('selected', ["media:{$gone->id}:", "media:{$kept->id}:", "document:{$document->id}:"]);
    $gone->delete();

    $component->call('bulkDelete')
        ->assertOk()
        ->assertSet('selected', [])
        ->assertDispatched('toast', fn (string $name, array $params) => $params['message'] === '2 arquivo(s) excluído(s) com sucesso. 1 já tinha(m) sido excluído(s) por outra pessoa.');

    expect(Media::count())->toBe(0)
        ->and(Document::count())->toBe(0);
});

test('bulk delete of only items that no longer exist warns instead of reporting a deletion', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $gone = Media::factory()->create(['path' => 'media/sumiu.jpg']);
    $component = Livewire::test(MediaLibraryIndex::class)->set('selected', ["media:{$gone->id}:"]);
    $gone->delete();

    $component->call('bulkDelete')
        ->assertOk()
        ->assertDispatched('toast', fn (string $name, array $params) => $params['variant'] === 'warning'
            && str_starts_with($params['message'], '0 arquivo(s) excluído(s)'));
});

test('bulk delete still answers 403 for an owner type the user may not delete', function () {
    Storage::fake('public');
    test()->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Só leitura de mídia', 'guard_name' => 'web']);
    $role->givePermissionTo(['media.view']);
    $user = User::factory()->create();
    $user->assignRole($role);
    $this->actingAs($user);
    $media = Media::factory()->create(['path' => 'media/protegido.jpg']);
    Storage::disk('public')->put($media->path, 'fake');

    Livewire::test(MediaLibraryIndex::class)
        ->set('selected', ["media:{$media->id}:"])
        ->call('bulkDelete')
        ->assertForbidden();

    $this->assertModelExists($media);
});

test('uploading to a folder the library does not offer is rejected and nothing is stored', function (string $source) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', $source)
        ->set('newMediaFiles', [UploadedFile::fake()->image('solta.jpg')])
        ->assertHasErrors(['source'])
        ->assertSet('newMediaFiles', []);

    expect(Media::count())->toBe(0);
})->with([
    'unknown folder' => 'Pasta inventada',
    'html' => '<script>alert(1)</script>',
    'too long' => str_repeat('a', 5000),
    'case differs' => 'documentos',
]);

test('every folder the library offers accepts an upload', function (string $source) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', $source)
        ->set('newMediaFiles', [UploadedFile::fake()->image('solta.jpg')])
        ->assertHasNoErrors();

    expect(Media::first()->source)->toBe($source);
})->with(MediaLibraryIndex::uploadSources());

test('the size of each file is read from the disk once and then served from a short cache', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['name' => 'ata.pdf', 'path' => 'media/ata.pdf', 'source' => 'Documentos']);
    Storage::disk('public')->put($media->path, str_repeat('a', 2048));

    $first = Livewire::test(MediaLibraryIndex::class);
    expect($first->viewData('totalSize'))->toBe(2048)
        ->and(Cache::has('media-library:size:'.md5($media->path)))->toBeTrue();

    // Mesmo com o arquivo mudando no disco, a próxima atualização usa o valor em cache.
    Storage::disk('public')->put($media->path, str_repeat('a', 4096));

    expect(Livewire::test(MediaLibraryIndex::class)->viewData('totalSize'))->toBe(2048);
});

test('deleting a file through the library forgets its cached size and the list stays right', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['path' => 'media/ata.pdf', 'source' => 'Documentos']);
    Storage::disk('public')->put($media->path, 'fake');

    $component = Livewire::test(MediaLibraryIndex::class);
    expect(Cache::has('media-library:size:'.md5($media->path)))->toBeTrue();

    $component->call('deleteItem', 'media', $media->id);

    expect(Cache::has('media-library:size:'.md5($media->path)))->toBeFalse()
        ->and($component->viewData('totalCount'))->toBe(0);
});

test('a missing file is never cached, so a new upload shows up right away', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['path' => 'media/depois.pdf', 'source' => 'Documentos']);

    expect(Livewire::test(MediaLibraryIndex::class)->viewData('totalCount'))->toBe(0);

    Storage::disk('public')->put($media->path, 'fake');

    expect(Livewire::test(MediaLibraryIndex::class)->viewData('totalCount'))->toBe(1);
});
