<?php

use App\Livewire\Admin\Documents\DocumentForm;
use App\Models\Category;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('saves a document for every file type the form accepts', function (string $fileName) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento aceito')
        ->set('files', [UploadedFile::fake()->create($fileName, 100)])
        ->call('save')
        ->assertHasNoErrors();

    $document = Document::where('title', 'Documento aceito')->firstOrFail();
    Storage::disk('public')->assertExists($document->file_path);
})->with([
    'pdf' => 'edital.pdf',
    'word' => 'oficio.docx',
    'legacy word' => 'oficio.doc',
    'excel' => 'planilha.xlsx',
    'powerpoint' => 'apresentacao.pptx',
    'opendocument text' => 'ata.odt',
    'plain text' => 'leia-me.txt',
    'csv' => 'dados.csv',
    'zip' => 'anexos.zip',
    'jpeg image' => 'foto.jpg',
    'png image' => 'mapa.png',
]);

test('saves legacy Office files that libmagic reports as OLE2, keeping their extension on disk', function (string $fileName, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento antigo')
        ->set('files', [UploadedFile::fake()->create($fileName, 10, $mimeType)])
        ->call('save')
        ->assertHasNoErrors();

    $document = Document::where('title', 'Documento antigo')->firstOrFail();
    expect($document->file_path)->toEndWith('.'.pathinfo($fileName, PATHINFO_EXTENSION));
    Storage::disk('public')->assertExists($document->file_path);
})->with([
    'word as CDFV2' => ['antigo.doc', 'application/CDFV2'],
    'excel as CDFV2' => ['planilha.xls', 'application/CDFV2'],
    'powerpoint as OLE storage' => ['slides.ppt', 'application/x-ole-storage'],
]);

test('keeps the extension of every legacy Office file dropped at once', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('files', [
            UploadedFile::fake()->create('memorando.doc', 10, 'application/CDFV2'),
            UploadedFile::fake()->create('controle.xls', 10, 'application/CDFV2'),
        ])
        ->call('save')
        ->assertHasNoErrors();

    expect(Document::where('title', 'memorando')->firstOrFail()->file_path)->toEndWith('.doc')
        ->and(Document::where('title', 'controle')->firstOrFail()->file_path)->toEndWith('.xls');
});

test('rejects a file type the form does not accept', function (string $fileName) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento recusado')
        ->set('files', [UploadedFile::fake()->create($fileName, 10)])
        ->call('save')
        ->assertHasErrors(['files.0' => 'extensions']);

    expect(Document::where('title', 'Documento recusado')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'php script' => 'shell.php',
    'windows executable' => 'setup.exe',
    'html page' => 'pagina.html',
    'svg image' => 'logo.svg',
]);

test('rejects a script disguised as a plain text file by its extension', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Script disfarçado')
        ->set('files', [UploadedFile::fake()->create('shell.php', 1, 'text/plain')])
        ->call('save')
        ->assertHasErrors(['files.0' => 'extensions']);

    expect(Document::where('title', 'Script disfarçado')->exists())->toBeFalse();
});

test('tells the user which extensions are accepted when the file extension is refused', function () {
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento recusado')
        ->set('files', [UploadedFile::fake()->create('setup.exe', 10)])
        ->call('save')
        ->assertSee('O campo arquivo deve conter uma das seguintes extensões: pdf, doc, docx');
});

test('rejects an allowed extension whose real content is something else and tells which types are accepted', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Página disfarçada')
        ->set('files', [UploadedFile::fake()->create('edital.pdf', 10, 'text/html')])
        ->call('save')
        ->assertHasErrors(['files.0'])
        ->assertSee('O campo arquivo deve ser um arquivo do tipo: pdf, doc, docx');

    expect(Document::where('title', 'Página disfarçada')->exists())->toBeFalse()
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('does not extend the legacy Office tolerance to a pdf reported as OLE2', function () {
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Pdf suspeito')
        ->set('files', [UploadedFile::fake()->create('edital.pdf', 10, 'application/CDFV2')])
        ->call('save')
        ->assertHasErrors(['files.0']);

    expect(Document::where('title', 'Pdf suspeito')->exists())->toBeFalse();
});

test('rejects a file larger than 10 MB', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Documento enorme')
        ->set('files', [UploadedFile::fake()->create('scan.pdf', 10241)])
        ->call('save')
        ->assertHasErrors(['files.0' => 'max']);

    expect(Document::where('title', 'Documento enorme')->exists())->toBeFalse();
});

test('creates no document when one of several dropped files is not an accepted type', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('files', [
            UploadedFile::fake()->create('ata.pdf', 10),
            UploadedFile::fake()->create('setup.exe', 10),
        ])
        ->call('save')
        ->assertHasErrors(['files.1' => 'extensions']);

    expect(Document::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('forbids saving a new document without documents.create', function () {
    Storage::fake('public');
    actingAsRole('Defensor');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Sem permissão')
        ->set('files', [UploadedFile::fake()->create('ata.pdf', 10)])
        ->call('save')
        ->assertForbidden();

    expect(Document::count())->toBe(0);
});

test('forbids dropping several files at once without documents.create', function () {
    Storage::fake('public');
    actingAsRole('Defensor');

    Livewire::test(DocumentForm::class)
        ->set('files', [
            UploadedFile::fake()->create('ata-01.pdf', 10),
            UploadedFile::fake()->create('ata-02.pdf', 10),
        ])
        ->call('save')
        ->assertForbidden();

    expect(Document::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('forbids editing a document with documents.create but without documents.update', function () {
    $this->seed(AclSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('documents.view', 'documents.create');
    $this->actingAs($user);
    $document = Document::factory()->create(['title' => 'Título original']);

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('title', 'Título alterado')
        ->call('save')
        ->assertForbidden();

    expect($document->refresh()->title)->toBe('Título original');
});

test('rejects an existing file path that the form never offered', function (string $path) {
    Storage::fake('public');
    actingAsRole('Administrador');
    Storage::disk('public')->put('photos/foto-de-outro-modulo.jpg', 'conteúdo');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Caminho inventado')
        ->set('useExistingFile', true)
        ->call('pickExistingFile', $path, 'Arquivo inventado')
        ->call('save')
        ->assertHasErrors(['files']);

    expect(Document::where('title', 'Caminho inventado')->exists())->toBeFalse();
})->with([
    'path traversal' => '../../.env',
    'file of another module' => 'photos/foto-de-outro-modulo.jpg',
    'file that does not exist' => 'documents/nao-existe.pdf',
]);

test('accepts an existing file picked from the media library', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $media = Media::factory()->create(['name' => 'Cartilha', 'path' => 'media/cartilha.pdf', 'source' => 'Documentos']);
    Storage::disk('public')->put($media->path, 'conteúdo');

    Livewire::test(DocumentForm::class)
        ->set('title', 'Cartilha da Defensoria')
        ->set('useExistingFile', true)
        ->call('pickExistingFile', $media->path, $media->name)
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('documents', ['title' => 'Cartilha da Defensoria', 'file_path' => 'media/cartilha.pdf']);
});

test('saves a document inside a document folder', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $folder = DocumentCategory::factory()->create();

    Livewire::test(DocumentForm::class)
        ->set('title', 'Resolução 01')
        ->set('documentCategoryId', (string) $folder->id)
        ->set('files', [UploadedFile::fake()->create('resolucao.pdf', 10)])
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('documents', ['title' => 'Resolução 01', 'document_category_id' => $folder->id]);
});

test('rejects a folder that is not a document folder', function (string $kind) {
    Storage::fake('public');
    actingAsRole('Administrador');
    $folderId = match ($kind) {
        'deleted folder' => '9999',
        'article category' => (string) Category::factory()->create()->id,
    };

    Livewire::test(DocumentForm::class)
        ->set('title', 'Pasta inválida')
        ->set('documentCategoryId', $folderId)
        ->set('files', [UploadedFile::fake()->create('ata.pdf', 10)])
        ->call('save')
        ->assertHasErrors(['documentCategoryId'])
        ->assertSee('O campo pasta selecionado é inválido.');

    expect(Document::where('title', 'Pasta inválida')->exists())->toBeFalse();
})->with(['deleted folder', 'article category']);

test('rejects an invalid folder when dropping several files at once', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(DocumentForm::class)
        ->set('documentCategoryId', '9999')
        ->set('files', [
            UploadedFile::fake()->create('ata-01.pdf', 10),
            UploadedFile::fake()->create('ata-02.pdf', 10),
        ])
        ->call('save')
        ->assertHasErrors(['documentCategoryId']);

    expect(Document::count())->toBe(0);
});

test('keeps a link-only document editable without adding a file', function () {
    actingAsRole('Administrador');
    $document = Document::factory()->linkOnly()->create(['title' => 'Portal', 'link' => 'https://exemplo.gov.br/portal']);

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('title', 'Portal da Transparência')
        ->call('save')
        ->assertHasNoErrors();

    expect($document->refresh())
        ->title->toBe('Portal da Transparência')
        ->link->toBe('https://exemplo.gov.br/portal')
        ->file_path->toBeNull();
});

test('rejects clearing the link of a document that has no file', function () {
    actingAsRole('Administrador');
    $document = Document::factory()->linkOnly()->create(['link' => 'https://exemplo.gov.br/portal']);

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('link', '')
        ->call('save')
        ->assertHasErrors(['files']);

    expect($document->refresh()->link)->toBe('https://exemplo.gov.br/portal');
});

test('the existing file picker stays valid JavaScript when a document title has quotes and an apostrophe', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['title' => 'Ata d\'Água "2026"', 'file_path' => 'documents/ata.pdf']);
    Storage::disk('public')->put($document->file_path, 'conteúdo');
    $backslash = chr(92);

    Livewire::test(DocumentForm::class)
        ->set('useExistingFile', true)
        ->assertDontSeeHtml('@js(')
        ->assertSeeHtml("Ata d{$backslash}u0027Água {$backslash}u00222026{$backslash}u0022");
});
