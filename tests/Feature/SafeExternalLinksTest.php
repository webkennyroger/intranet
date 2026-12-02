<?php

use App\Livewire\Admin\Documents\DocumentForm;
use App\Livewire\Admin\Events\EventForm;
use App\Models\Document;
use App\Models\Event;
use Livewire\Livewire;

// Links de eventos e documentos só viram href se forem http/https: a regra "url"
// sem parâmetros aceita ftp:, file: e data:, e dados antigos podem ter até
// javascript:. Vale ao salvar (regra url:http,https) e ao exibir (safeLink()).

test('an event link is safe only when it is an http or https URL', function (?string $link, ?string $expected) {
    expect(Event::factory()->make(['link' => $link])->safeLink())->toBe($expected);
})->with([
    'https' => ['https://sei.exemplo.gov.br/inscricao', 'https://sei.exemplo.gov.br/inscricao'],
    'http' => ['http://exemplo.gov.br/evento', 'http://exemplo.gov.br/evento'],
    'javascript' => ['javascript:alert(1)', null],
    'data' => ['data:text/html,<script>alert(1)</script>', null],
    'ftp' => ['ftp://exemplo.gov.br/arquivo', null],
    'file' => ['file:///etc/passwd', null],
    'no scheme' => ['exemplo.gov.br/evento', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

test('a document link is safe only when it is an http or https URL, and the primary URL falls back to the file', function () {
    $safe = Document::factory()->make(['file_path' => 'documents/edital.pdf', 'link' => 'https://exemplo.gov.br/edital']);
    $unsafe = Document::factory()->make(['file_path' => 'documents/edital.pdf', 'link' => 'javascript:alert(1)']);
    $unsafeOnly = Document::factory()->make(['file_path' => null, 'link' => 'ftp://exemplo.gov.br/edital']);

    expect($safe->safeLink())->toBe('https://exemplo.gov.br/edital')
        ->and($safe->url())->toBe('https://exemplo.gov.br/edital')
        ->and($unsafe->safeLink())->toBeNull()
        ->and($unsafe->url())->toContain('documents/edital.pdf')
        ->and($unsafeOnly->safeLink())->toBeNull()
        ->and($unsafeOnly->url())->toBeNull();
});

test('the event and document forms refuse a link that is not http or https', function (string $component, string $link) {
    actingAsRole('Administrador');

    Livewire::test($component)
        ->set('link', $link)
        ->call('save')
        ->assertHasErrors('link');
})->with([
    'event ftp' => [EventForm::class, 'ftp://exemplo.gov.br/arquivo'],
    'event file' => [EventForm::class, 'file:///etc/passwd'],
    'event data' => [EventForm::class, 'data:text/html,x'],
    'document ftp' => [DocumentForm::class, 'ftp://exemplo.gov.br/arquivo'],
    'document file' => [DocumentForm::class, 'file:///etc/passwd'],
    'document data' => [DocumentForm::class, 'data:text/html,x'],
]);

test('the event and document forms accept an https link', function (string $component) {
    actingAsRole('Administrador');

    Livewire::test($component)
        ->set('link', 'https://exemplo.gov.br/pagina')
        ->call('save')
        ->assertHasNoErrors('link');
})->with([EventForm::class, DocumentForm::class]);

test('the public documents page does not link a legacy document whose link has another scheme', function () {
    actingAsRole('Defensor');
    Document::factory()->create(['title' => 'Edital Antigo', 'file_path' => null, 'link' => 'javascript:alert(1)', 'is_published' => true]);
    Document::factory()->create(['title' => 'Edital Novo', 'file_path' => null, 'link' => 'https://exemplo.gov.br/novo', 'is_published' => true]);

    $this->get(route('documents.index'))
        ->assertOk()
        ->assertDontSee('javascript:alert(1)', false)
        ->assertSee('https://exemplo.gov.br/novo', false);
});
