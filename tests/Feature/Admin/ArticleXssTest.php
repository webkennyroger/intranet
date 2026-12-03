<?php

use App\Livewire\Admin\Articles\ArticleForm;
use App\Models\Article;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * O corpo do artigo vem do navegador ($wire.set('body', ...)) e os campos
 * personalizados e uploads também: o formulário precisa limpar o HTML, aceitar
 * só endereços http(s) nos links e só tipos de arquivo previstos nos envios,
 * senão quem edita artigos grava script, link `javascript:` ou um `.php`
 * no disco público.
 */

/**
 * Formulário de artigo novo com todos os campos obrigatórios preenchidos.
 */
function newArticleFormFilledIn(): Testable
{
    return Livewire::test(ArticleForm::class)
        ->set('title', 'Artigo de teste')
        ->set('excerpt', 'Resumo do artigo')
        ->set('body', '<p>Conteúdo</p>')
        ->set('coverColor', '#064e3b')
        ->set('coverIcon', 'newspaper');
}

test('saving an article removes dangerous markup from the body but keeps the text', function (string $payload, string $forbidden) {
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->set('body', '<p>Texto seguro</p>'.$payload)
        ->call('save')
        ->assertHasNoErrors();

    expect(Article::firstOrFail()->body)->toContain('Texto seguro')->not->toContain($forbidden);
})->with([
    'script tag' => ['<script>alert(1)</script>', 'alert(1)'],
    'event handler' => ['<img src="/storage/a.png" onerror="alert(1)">', 'onerror'],
    'javascript link' => ['<a href="javascript:alert(1)">link</a>', 'javascript:'],
    'iframe' => ['<iframe src="https://evil.example"></iframe>', 'iframe'],
]);

test('editing an article that already has a dangerous body cleans it when saved', function () {
    actingAsRole('Administrador');
    $article = Article::factory()->create(['body' => '<p>Texto antigo</p><script>alert(1)</script><img src="x" onerror="alert(2)">']);

    Livewire::test(ArticleForm::class, ['article' => $article])->call('save')->assertHasNoErrors();

    expect($article->refresh()->body)->toContain('Texto antigo')
        ->not->toContain('<script')
        ->not->toContain('onerror');
});

test('a link custom field rejects every address that is not http or https', function (string $address, string $message) {
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'link')
        ->set('customFields.0.label', 'Edital')
        ->set('customFields.0.value', $address)
        ->call('save')
        ->assertHasErrors(['customFields.0.value'])
        ->assertSee($message);

    expect(Article::count())->toBe(0);
})->with([
    'javascript' => ['javascript:alert(document.cookie)', 'O campo endereço do link tem um formato inválido.'],
    'data html' => ['data:text/html,<script>alert(1)</script>', 'O campo endereço do link tem um formato inválido.'],
    'vbscript' => ['vbscript:msgbox(1)', 'O campo endereço do link tem um formato inválido.'],
    'protocol relative' => ['//evil.example/phishing', 'O campo endereço do link tem um formato inválido.'],
    'ftp' => ['ftp://exemplo.gov.br/arquivo', 'O campo endereço do link tem um formato inválido.'],
    'no scheme' => ['exemplo.gov.br/edital', 'O campo endereço do link tem um formato inválido.'],
    'empty' => ['', 'O campo endereço do link é obrigatório.'],
]);

test('a link custom field accepts http and https addresses', function (string $address) {
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'link')
        ->set('customFields.0.label', 'Edital')
        ->set('customFields.0.value', $address)
        ->call('save')
        ->assertHasNoErrors();

    expect(Article::firstOrFail()->custom_fields)->toBe([['type' => 'link', 'label' => 'Edital', 'value' => $address]]);
})->with([
    'https' => 'https://exemplo.gov.br/edital.pdf?ano=2026#anexo',
    'http' => 'http://exemplo.gov.br/edital',
]);

test('a text custom field is not forced to be an address', function () {
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.label', 'Prazo')
        ->set('customFields.0.value', 'Até 10 dias úteis')
        ->call('save')
        ->assertHasNoErrors();

    expect(Article::firstOrFail()->custom_fields[0]['value'])->toBe('Até 10 dias úteis');
});

test('the featured image rejects files that are not jpg, png, gif or webp images', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->set('featuredImage', UploadedFile::fake()->create($name, 10, $mimeType))
        ->assertHasErrors(['featuredImage'])
        ->call('save')
        ->assertHasErrors(['featuredImage']);

    expect(Article::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'php script' => ['shell.php', 'application/x-httpd-php'],
    'windows executable' => ['virus.exe', 'application/x-msdownload'],
    'svg with script' => ['vetor.svg', 'image/svg+xml'],
    'bmp image' => ['foto.bmp', 'image/bmp'],
]);

test('the featured image accepts jpg, png, gif and webp images', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->set('featuredImage', UploadedFile::fake()->create($name, 10, $mimeType))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists(Article::firstOrFail()->featured_image);
})->with([
    'jpg' => ['capa.jpg', 'image/jpeg'],
    'png' => ['capa.png', 'image/png'],
    'gif' => ['capa.gif', 'image/gif'],
    'webp' => ['capa.webp', 'image/webp'],
]);

test('an attachment field rejects files that are not documents, archives or images', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'arquivo')
        ->set('customFields.0.label', 'Anexo')
        ->set('customFields.0.file', UploadedFile::fake()->create($name, 10, $mimeType))
        ->call('save')
        ->assertHasErrors(['customFields.0.file'])
        ->assertSee('O campo arquivo deve conter uma das seguintes extensões: pdf, doc, docx, xls, xlsx, ppt, pptx, txt, zip, jpg, jpeg, png, gif, webp.');

    expect(Article::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'php script' => ['shell.php', 'application/x-httpd-php'],
    'windows executable' => ['virus.exe', 'application/x-msdownload'],
    'html page' => ['pagina.html', 'text/html'],
    'javascript' => ['script.js', 'text/javascript'],
    'svg with script' => ['vetor.svg', 'image/svg+xml'],
]);

test('an attachment is rejected when its content is not what its name says', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'arquivo')
        ->set('customFields.0.label', 'Anexo')
        ->set('customFields.0.file', UploadedFile::fake()->create('inocente.pdf', 10, 'text/html'))
        ->call('save')
        ->assertHasErrors(['customFields.0.file'])
        ->assertSee('O campo arquivo deve ser um arquivo do tipo: pdf, doc, docx, xls, xlsx, ppt, pptx, txt, zip, jpg, jpeg, png, gif, webp.');

    expect(Article::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('an attachment field accepts the documents, archives and images of the short list', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'arquivo')
        ->set('customFields.0.label', 'Anexo')
        ->set('customFields.0.file', UploadedFile::fake()->create($name, 10, $mimeType))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists(Article::firstOrFail()->custom_fields[0]['value']);
})->with([
    'pdf' => ['edital.pdf', 'application/pdf'],
    'doc' => ['oficio.doc', 'application/msword'],
    'old doc detected as CDFV2' => ['antigo.doc', 'application/CDFV2'],
    'old xls detected as CDFV2' => ['antiga.xls', 'application/CDFV2'],
    'old ppt detected as CDFV2' => ['antiga.ppt', 'application/CDFV2'],
    'docx' => ['oficio.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xls' => ['planilha.xls', 'application/vnd.ms-excel'],
    'xlsx' => ['planilha.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'ppt' => ['slides.ppt', 'application/vnd.ms-powerpoint'],
    'pptx' => ['slides.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    'txt' => ['leia-me.txt', 'text/plain'],
    'zip' => ['pacote.zip', 'application/zip'],
    'png' => ['mapa.png', 'image/png'],
]);

test('a legacy Word attachment detected as CDFV2 is stored with the .doc extension', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'arquivo')
        ->set('customFields.0.label', 'Memorando')
        ->set('customFields.0.file', UploadedFile::fake()->create('memorando.doc', 10, 'application/CDFV2'))
        ->call('save')
        ->assertHasNoErrors();

    $path = Article::firstOrFail()->custom_fields[0]['value'];

    expect($path)->toStartWith('articles/custom/')->toEndWith('.doc');
    Storage::disk('public')->assertExists($path);
});

test('an image field rejects files that are not images', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    newArticleFormFilledIn()
        ->call('addCustomField')
        ->set('customFields.0.type', 'imagem')
        ->set('customFields.0.label', 'Gráfico')
        ->set('customFields.0.file', UploadedFile::fake()->create($name, 10, $mimeType))
        ->call('save')
        ->assertHasErrors(['customFields.0.file']);

    expect(Article::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'pdf document' => ['manual.pdf', 'application/pdf'],
    'php script' => ['shell.php', 'application/x-httpd-php'],
    'bmp image' => ['foto.bmp', 'image/bmp'],
]);

test('the body image rejects files that are not jpg, png, gif or webp images', function (string $name, string $mimeType) {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(ArticleForm::class)
        ->set('bodyImage', UploadedFile::fake()->create($name, 10, $mimeType))
        ->assertHasErrors(['bodyImage'])
        ->assertNotDispatched('tiptap-image-inserted');

    expect(Storage::disk('public')->allFiles('articles/body'))->toBe([]);
})->with([
    'php script' => ['shell.php', 'application/x-httpd-php'],
    'windows executable' => ['virus.exe', 'application/x-msdownload'],
    'svg with script' => ['vetor.svg', 'image/svg+xml'],
    'bmp image' => ['foto.bmp', 'image/bmp'],
]);

test('the body image error is shown next to the editor', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    Livewire::test(ArticleForm::class)
        ->set('bodyImage', UploadedFile::fake()->create('foto.bmp', 10, 'image/bmp'))
        ->assertSee('O campo imagem deve ser um arquivo do tipo: jpg, jpeg, png, gif, webp.');
});

test('a refused featured image does not break the form when another action validates later and clears the errors', function () {
    Storage::fake('public');
    actingAsRole('Administrador');

    // O erro do destaque some quando outra ação (aqui, a imagem do corpo) valida: a prévia
    // não pode depender dele, senão temporaryUrl() de um PDF derruba o formulário.
    newArticleFormFilledIn()
        ->set('featuredImage', UploadedFile::fake()->create('edital.pdf', 10, 'application/pdf'))
        ->assertHasErrors(['featuredImage'])
        ->set('bodyImage', UploadedFile::fake()->image('foto.jpg'))
        ->assertHasNoErrors()
        ->assertOk();
});
