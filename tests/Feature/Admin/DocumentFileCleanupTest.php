<?php

use App\Livewire\Admin\Documents\DocumentForm;
use App\Livewire\Admin\Documents\DocumentIndex;
use App\Models\Document;
use App\Models\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('deleting a document removes its uploaded file from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/regimento.pdf']);
    Storage::disk('public')->put('documents/regimento.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)->call('delete', $document->id);

    $this->assertModelMissing($document);
    Storage::disk('public')->assertMissing('documents/regimento.pdf');
});

test('deleting a document keeps the file while another document still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $first = Document::factory()->create(['file_path' => 'documents/compartilhado.pdf']);
    $second = Document::factory()->create(['file_path' => 'documents/compartilhado.pdf']);
    Storage::disk('public')->put('documents/compartilhado.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)->call('delete', $first->id);

    $this->assertModelMissing($first);
    Storage::disk('public')->assertExists('documents/compartilhado.pdf');

    Livewire::test(DocumentIndex::class)->call('delete', $second->id);

    $this->assertModelMissing($second);
    Storage::disk('public')->assertMissing('documents/compartilhado.pdf');
});

test('deleting a document keeps a file that an event also uses', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/edital.pdf']);
    Event::factory()->create(['file_path' => 'documents/edital.pdf']);
    Storage::disk('public')->put('documents/edital.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)->call('delete', $document->id);

    $this->assertModelMissing($document);
    Storage::disk('public')->assertExists('documents/edital.pdf');
});

test('bulk deleting documents removes their files but keeps the ones still in use', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $loose = Document::factory()->create(['file_path' => 'documents/avulso.pdf']);
    $shared = Document::factory()->create(['file_path' => 'documents/em-uso.pdf']);
    Event::factory()->create(['file_path' => 'documents/em-uso.pdf']);
    Storage::disk('public')->put('documents/avulso.pdf', 'conteúdo');
    Storage::disk('public')->put('documents/em-uso.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)
        ->set('selected', [$loose->id, $shared->id])
        ->call('bulkDelete');

    $this->assertModelMissing($loose);
    $this->assertModelMissing($shared);
    Storage::disk('public')->assertMissing('documents/avulso.pdf');
    Storage::disk('public')->assertExists('documents/em-uso.pdf');
});

test('bulk deleting two documents that share a file removes the file with the last one', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $first = Document::factory()->create(['file_path' => 'documents/dividido.pdf']);
    $second = Document::factory()->create(['file_path' => 'documents/dividido.pdf']);
    Storage::disk('public')->put('documents/dividido.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    expect(Document::count())->toBe(0);
    Storage::disk('public')->assertMissing('documents/dividido.pdf');
});

test('replacing the file of a document removes the old file from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/antigo.pdf']);
    Storage::disk('public')->put('documents/antigo.pdf', 'conteúdo antigo');

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('files', [UploadedFile::fake()->create('novo.pdf', 10)])
        ->call('save')
        ->assertHasNoErrors();

    $document->refresh();
    expect($document->file_path)->not->toBe('documents/antigo.pdf');
    Storage::disk('public')->assertExists($document->file_path);
    Storage::disk('public')->assertMissing('documents/antigo.pdf');
});

test('replacing the file of a document keeps the old file while another document still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/compartilhado.pdf']);
    Document::factory()->create(['file_path' => 'documents/compartilhado.pdf']);
    Storage::disk('public')->put('documents/compartilhado.pdf', 'conteúdo');

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('files', [UploadedFile::fake()->create('novo.pdf', 10)])
        ->call('save')
        ->assertHasNoErrors();

    expect($document->refresh()->file_path)->not->toBe('documents/compartilhado.pdf');
    Storage::disk('public')->assertExists('documents/compartilhado.pdf');
});

test('replacing the file by one picked from another document removes the old file and keeps the picked one', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/antigo.pdf']);
    $other = Document::factory()->create(['title' => 'Outro documento', 'file_path' => 'documents/escolhido.pdf']);
    Storage::disk('public')->put('documents/antigo.pdf', 'conteúdo antigo');
    Storage::disk('public')->put('documents/escolhido.pdf', 'conteúdo escolhido');

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('useExistingFile', true)
        ->call('pickExistingFile', $other->file_path, $other->title)
        ->call('save')
        ->assertHasNoErrors();

    expect($document->refresh()->file_path)->toBe('documents/escolhido.pdf');
    Storage::disk('public')->assertMissing('documents/antigo.pdf');
    Storage::disk('public')->assertExists('documents/escolhido.pdf');
});

test('editing a document without a new file leaves its file on the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $document = Document::factory()->create(['file_path' => 'documents/atual.pdf']);
    Storage::disk('public')->put('documents/atual.pdf', 'conteúdo');

    Livewire::test(DocumentForm::class, ['document' => $document])
        ->set('title', 'Título novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($document->refresh()->file_path)->toBe('documents/atual.pdf');
    Storage::disk('public')->assertExists('documents/atual.pdf');
});

test('deleting a link-only document works and leaves other files alone', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $linkOnly = Document::factory()->linkOnly()->create();
    $withFile = Document::factory()->create(['file_path' => 'documents/outro.pdf']);
    Storage::disk('public')->put('documents/outro.pdf', 'conteúdo');

    Livewire::test(DocumentIndex::class)->call('delete', $linkOnly->id);

    $this->assertModelMissing($linkOnly);
    $this->assertModelExists($withFile);
    Storage::disk('public')->assertExists('documents/outro.pdf');
});

test('bulk deleting a link-only document works', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $linkOnly = Document::factory()->linkOnly()->create();

    Livewire::test(DocumentIndex::class)
        ->set('selected', [$linkOnly->id])
        ->call('bulkDelete');

    $this->assertModelMissing($linkOnly);
});

test('the admin table lists a link-only document pointing at its link', function () {
    actingAsRole('Administrador');
    $document = Document::factory()->linkOnly()->create(['title' => 'Portal da Transparência', 'link' => 'https://exemplo.gov.br/transparencia']);

    Livewire::test(DocumentIndex::class)
        ->assertSee('Portal da Transparência')
        ->assertSeeHtml('href="https://exemplo.gov.br/transparencia"');

    expect($document->fileUrl())->toBeNull()
        ->and($document->size())->toBe(0);
});
