<?php

use App\Livewire\Admin\Documents\DocumentForm;
use App\Livewire\Admin\Events\EventForm;
use App\Livewire\Admin\MediaLibraryIndex;
use App\Livewire\Admin\Photos\PhotoAlbumForm;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Media;
use App\Models\Photo;
use App\Services\UploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

/*
 * Uploads forjados: o NOME promete uma coisa (.jpg, .pdf...) e o CONTEÚDO é outra
 * (script PHP, página HTML, SVG com <script>, arquivo OLE2/CDFV2 qualquer). O servidor
 * confere o conteúdo real, então cada tela de envio tem de recusar com erro de
 * validação e NÃO gravar nada no disco público (que é servido direto pelo nginx).
 *
 * Nota sobre o isolamento: Storage::fake('public') limpa e usa storage/framework/testing/disks/public.
 * Dois processos de teste ao mesmo tempo (ex.: dois terminais ou agentes) disputariam essa pasta e um
 * apagaria os arquivos do outro, derrubando asserções como Storage::...->allFiles(). Para rodar em
 * paralelo, defina TEST_TOKEN distinto por processo (o Laravel passa a usar disks/public_test_{token}).
 */

/**
 * Conteúdos forjados, indexados por um rótulo legível: [conteúdo, tipo que o libmagic informaria].
 *
 * @return array<string, array{0: string, 1: string}>
 */
function forgedUploadContents(): array
{
    return [
        'php' => ['<?php system($_GET["c"]); ?>', 'text/x-php'],
        'html' => ['<!DOCTYPE html><html><body><script>alert(document.cookie)</script></body></html>', 'text/html'],
        'svg' => ['<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>', 'image/svg+xml'],
        // Cabeçalho de um arquivo composto OLE2 (o "CDFV2" do Word/Excel antigo), sem nada dentro.
        'cdfv2' => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 1016), 'application/CDFV2'],
    ];
}

/**
 * O arquivo forjado como o Livewire o enxerga nos testes: o conteúdo é o forjado e o
 * tipo informado é o que o libmagic detectaria nele. (O upload de teste do Livewire
 * não lê o conteúdo: pega o tipo do nome do arquivo temporário, e sem isso um "capa.jpg"
 * com PHP dentro passaria por JPEG. A leitura do conteúdo de verdade é testada com
 * arquivos reais no último teste deste arquivo.)
 */
function forgedUpload(string $name, string $kind): UploadedFile
{
    [$content, $mime] = forgedUploadContents()[$kind];

    return UploadedFile::fake()->createWithContent($name, $content)->mimeType($mime);
}
/** Casos para campos que só aceitam IMAGEM (capa do evento, fotos do álbum). */
dataset('forged images', [
    'php as jpg' => ['capa.jpg', 'php'],
    'html as jpg' => ['capa.jpg', 'html'],
    'svg as jpg' => ['capa.jpg', 'svg'],
    'svg as svg' => ['logo.svg', 'svg'],
    'cdfv2 as jpg' => ['capa.jpg', 'cdfv2'],
    'cdfv2 as png' => ['foto.png', 'cdfv2'],
]);

/** Casos para campos de ANEXO/DOCUMENTO (extensões de escritório e imagens comuns). */
dataset('forged attachments', [
    'php as pdf' => ['anexo.pdf', 'php'],
    'php as jpg' => ['anexo.jpg', 'php'],
    'php as legacy doc' => ['anexo.doc', 'php'],
    'html as docx' => ['anexo.docx', 'html'],
    'html as pdf' => ['anexo.pdf', 'html'],
    'svg as png' => ['anexo.png', 'svg'],
    'cdfv2 as pdf' => ['anexo.pdf', 'cdfv2'],
    'cdfv2 as png' => ['anexo.png', 'cdfv2'],
    'cdfv2 as docx' => ['anexo.docx', 'cdfv2'],
]);

test('the event form refuses a forged cover image and stores nothing', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(EventForm::class)
        ->set('coverImage', forgedUpload($name, $kind))
        ->assertHasErrors(['coverImage'])
        ->assertSet('coverImage', null);

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Event::count())->toBe(0);
})->with('forged images');

test('the event form drops a forged cover on the spot, so saving afterwards creates the event with no cover and no file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    // A capa recusada é descartada já ao escolher (updatedCoverImage): o save() seguinte não a vê.
    Livewire::test(EventForm::class)
        ->set('title', 'Evento Com Capa Forjada')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->set('coverImage', forgedUpload('capa.jpg', 'php'))
        ->call('save')
        ->assertSet('coverImage', null);

    $this->assertDatabaseHas('events', ['title' => 'Evento Com Capa Forjada', 'cover_image' => null]);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('the event form refuses a forged attachment and stores nothing', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');
    $category = EventCategory::factory()->create();

    Livewire::test(EventForm::class)
        ->set('title', 'Evento Com Anexo Forjado')
        ->set('startsAt', '2026-10-20T09:00')
        ->set('categoryId', $category->id)
        ->set('file', forgedUpload($name, $kind))
        ->call('save')
        ->assertHasErrors(['file']);

    $this->assertDatabaseMissing('events', ['title' => 'Evento Com Anexo Forjado']);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with('forged attachments');

test('the document form refuses a forged file and stores nothing', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento Forjado')
        ->set('files', [forgedUpload($name, $kind)])
        ->call('save')
        ->assertHasErrors(['files.0']);

    $this->assertDatabaseMissing('documents', ['title' => 'Documento Forjado']);
    expect(Document::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with('forged attachments');

test('dropping several files at once refuses the whole batch when one of them is forged', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('files', [
            UploadedFile::fake()->create('legitimo.pdf', 20),
            forgedUpload('forjado.pdf', 'php'),
        ])
        ->call('save')
        ->assertHasErrors(['files.1']);

    // Nem o arquivo legítimo é gravado: a validação roda antes de qualquer escrita.
    expect(Document::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('the photo album form drops a forged image, explains why and stores nothing', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [forgedUpload($name, $kind)])
        ->assertHasErrors(['newPhotos'])
        ->assertSet('newPhotos', [])
        ->set('title', 'Álbum Forjado')
        ->call('save');

    // O álbum até pode ser criado (só com o título), mas sem nenhuma foto e sem arquivo no disco.
    expect(Photo::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with('forged images');

test('the photo album form keeps the real image and drops only the forged one dropped with it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(PhotoAlbumForm::class)
        ->set('newPhotos', [
            UploadedFile::fake()->image('real.jpg', 100, 100),
            forgedUpload('forjada.jpg', 'php'),
        ])
        ->assertHasErrors(['newPhotos'])
        ->assertCount('newPhotos', 1)
        ->set('title', 'Álbum Misto')
        ->call('save');

    expect(Photo::count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);
});

test('the media library refuses a forged upload, empties the list and stores nothing', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Documentos')
        ->set('newMediaFiles', [forgedUpload($name, $kind)])
        ->assertHasErrors(['newMediaFiles.0'])
        ->assertSet('newMediaFiles', []);

    expect(Media::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with('forged attachments');

test('the media library refuses a forged image even though its name is an accepted extension', function (string $name, string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(MediaLibraryIndex::class)
        ->set('source', 'Galeria')
        ->set('newMediaFiles', [forgedUpload($name, $kind)])
        ->assertHasErrors(['newMediaFiles.0']);

    expect(Media::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with('forged images');

test('the validation rules read the real bytes of a forged file, not the name or the type the browser claims', function (string $name, string $kind) {
    [$content] = forgedUploadContents()[$kind];
    $path = tempnam(sys_get_temp_dir(), 'forjado');
    file_put_contents($path, $content);

    try {
        // Arquivo REAL (não o "fake" do Laravel, que só repete o tipo do nome): o tipo vem do libmagic.
        $upload = new UploadedFile($path, $name, 'image/jpeg', null, true);

        $attachment = Validator::make(['file' => $upload], ['file' => ['file', ...UploadRules::types(['jpg', 'jpeg', 'png', 'pdf', 'docx'])]]);
        $image = Validator::make(['file' => $upload], ['file' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif']);

        expect($attachment->fails())->toBeTrue()
            ->and($image->fails())->toBeTrue();
    } finally {
        @unlink($path);
    }
})->with([
    'php as jpg' => ['capa.jpg', 'php'],
    'html as jpg' => ['capa.jpg', 'html'],
    'svg as png' => ['capa.png', 'svg'],
    'cdfv2 as jpg' => ['capa.jpg', 'cdfv2'],
    'cdfv2 as pdf' => ['anexo.pdf', 'cdfv2'],
    'html as pdf' => ['anexo.pdf', 'html'],
]);
