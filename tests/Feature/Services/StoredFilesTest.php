<?php

use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\CouncilProcess;
use App\Models\Document;
use App\Models\Event;
use App\Models\Media;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\ServiceLink;
use App\Models\Training;
use App\Models\Video;
use App\Services\HtmlSanitizer;
use App\Services\StoredFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Cria no banco um registro cuja coluna `tabela.coluna` aponta para o arquivo,
 * do jeito que o sistema guarda: caminho puro nas colunas de caminho, e a URL
 * `/storage/...` (com os segmentos em %XX, como o navegador copia) nas colunas
 * de link, no HTML do artigo e no JSON.
 */
function createRecordReferencing(string $column, string $path): Model
{
    $url = 'http://localhost/storage/'.implode('/', array_map('rawurlencode', explode('/', $path)));

    return match ($column) {
        'articles.featured_image' => Article::factory()->create(['featured_image' => $path]),
        'articles.custom_fields' => Article::factory()->create(['custom_fields' => [['type' => 'arquivo', 'label' => 'Anexo', 'value' => $path]]]),
        'articles.body' => Article::factory()->create(['body' => '<p>Veja</p><img src="/storage/'.$path.'" style="width: 50%">']),
        'birthday_banners.image_path' => BirthdayBanner::factory()->create(['image_path' => $path]),
        'council_processes.external_url' => CouncilProcess::factory()->create(['external_url' => $url]),
        'documents.file_path' => Document::factory()->create(['file_path' => $path]),
        'documents.link' => Document::factory()->create(['file_path' => null, 'link' => $url]),
        'events.cover_image' => Event::factory()->create(['cover_image' => $path]),
        'events.file_path' => Event::factory()->create(['file_path' => $path]),
        'events.link' => Event::factory()->create(['link' => $url]),
        'media.path' => Media::factory()->create(['path' => $path]),
        'photo_albums.cover_image_path' => PhotoAlbum::factory()->create(['cover_image_path' => $path]),
        'photos.image_path' => Photo::factory()->create(['image_path' => $path]),
        'service_links.url' => ServiceLink::factory()->create(['url' => $url]),
        'trainings.links' => Training::factory()->create(['links' => [['label' => 'Material', 'url' => $url]]]),
        'videos.thumbnail_path' => Video::factory()->create(['thumbnail_path' => $path]),
        'videos.url' => Video::factory()->create(['url' => $url]),
    };
}

/**
 * @return list<string> Toda "tabela.coluna" registrada em StoredFiles::REFERENCES.
 */
function registeredStoredFileColumns(): array
{
    $columns = [];

    foreach (StoredFiles::REFERENCES as $table => $kinds) {
        foreach ($kinds as $kindColumns) {
            foreach ($kindColumns as $column) {
                $columns[] = "{$table}.{$column}";
            }
        }
    }

    return $columns;
}

/**
 * @return list<string> As colunas que createRecordReferencing() sabe preencher.
 */
function protectedStoredFileColumns(): array
{
    return [
        'articles.featured_image',
        'articles.custom_fields',
        'articles.body',
        'birthday_banners.image_path',
        'council_processes.external_url',
        'documents.file_path',
        'documents.link',
        'events.cover_image',
        'events.file_path',
        'events.link',
        'media.path',
        'photo_albums.cover_image_path',
        'photos.image_path',
        'service_links.url',
        'trainings.links',
        'videos.thumbnail_path',
        'videos.url',
    ];
}

/**
 * Colunas com nome de arquivo/caminho/link que NÃO guardam um arquivo do disco
 * "public" (e o motivo) — ficam fora do registro de propósito.
 *
 * @return array<string, string>
 */
function ignoredStoredFileColumns(): array
{
    return [
        'articles.cover_color' => 'cor hexadecimal da capa, não um arquivo',
        'articles.cover_icon' => 'nome de ícone Font Awesome',
        'articles.cover_label' => 'texto do selo da capa',
        'categories.icon' => 'nome de ícone Font Awesome',
        'service_links.icon' => 'nome de ícone Font Awesome',
    ];
}

/**
 * Nome de coluna que sugere arquivo, caminho, imagem ou link. Chaves
 * estrangeiras (`*_id`) ficam de fora: guardam um id, nunca um caminho.
 */
function looksLikeStoredFileColumn(string $column): bool
{
    return ! str_ends_with($column, '_id')
        && preg_match('/(^|_)(path|image|img|cover|file|attachment|photo|picture|thumbnail|thumb|avatar|logo|banner|icon|document|media|upload|url|link)s?(_|$)/', $column) === 1;
}

test('deletes a file that no record references and reports it', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/solto.pdf', 'conteúdo');

    $deleted = StoredFiles::deleteIfUnreferenced('documents/solto.pdf');

    expect($deleted)->toBeTrue();
    Storage::disk('public')->assertMissing('documents/solto.pdf');
});

test('keeps a file shared by two records until the last one is gone', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/compartilhado.pdf', 'conteúdo');
    $document = Document::factory()->create(['file_path' => 'documents/compartilhado.pdf']);
    $event = Event::factory()->create(['file_path' => 'documents/compartilhado.pdf']);

    $document->delete();
    $keptAfterFirstDeletion = StoredFiles::deleteIfUnreferenced('documents/compartilhado.pdf');

    expect($keptAfterFirstDeletion)->toBeFalse();
    Storage::disk('public')->assertExists('documents/compartilhado.pdf');

    $event->delete();
    $deletedAfterLastDeletion = StoredFiles::deleteIfUnreferenced('documents/compartilhado.pdf');

    expect($deletedAfterLastDeletion)->toBeTrue();
    Storage::disk('public')->assertMissing('documents/compartilhado.pdf');
});

test('keeps an album cover that is also a photo of the album when the photo is deleted', function () {
    Storage::fake('public');
    Storage::disk('public')->put('photos/capa.jpg', 'imagem');
    $album = PhotoAlbum::factory()->create(['cover_image_path' => 'photos/capa.jpg']);
    $photo = Photo::factory()->for($album, 'album')->create(['image_path' => 'photos/capa.jpg']);

    $photo->delete();

    expect(StoredFiles::deleteIfUnreferenced('photos/capa.jpg'))->toBeFalse();
    Storage::disk('public')->assertExists('photos/capa.jpg');
});

test('every registered column protects the file it points to', function (string $column) {
    Storage::fake('public');
    $path = 'compartilhado/Relatório Final.pdf';
    Storage::disk('public')->put($path, 'conteúdo');
    $record = createRecordReferencing($column, $path);

    expect(StoredFiles::isReferenced($path))->toBeTrue()
        ->and(StoredFiles::deleteIfUnreferenced($path))->toBeFalse();
    Storage::disk('public')->assertExists($path);

    $record->delete();

    expect(StoredFiles::isReferenced($path))->toBeFalse()
        ->and(StoredFiles::deleteIfUnreferenced($path))->toBeTrue();
    Storage::disk('public')->assertMissing($path);
})->with(protectedStoredFileColumns());

test('has a protection case for every column in the registry', function () {
    expect(protectedStoredFileColumns())->toEqualCanonicalizing(registeredStoredFileColumns());
});

test('finds a JSON reference even though Eloquent stores the slashes and accents escaped', function () {
    Storage::fake('public');
    $path = 'articles/custom/Relatório Final.pdf';
    Storage::disk('public')->put($path, 'conteúdo');
    Article::factory()->create(['custom_fields' => [['type' => 'arquivo', 'label' => 'Relatório', 'value' => $path]]]);

    $storedJson = DB::table('articles')->value('custom_fields');

    expect($storedJson)->toContain('articles\/custom\/Relat\u00f3rio Final.pdf')
        ->and($storedJson)->not->toContain($path)
        ->and(StoredFiles::isReferenced($path))->toBeTrue();
});

test('finds the file inside the article body however the URL was written', function (string $path, string $src) {
    Article::factory()->create(['body' => '<p><img src="'.$src.'"></p>']);

    expect(StoredFiles::isReferenced($path))->toBeTrue();
})->with([
    'relative' => ['articles/body/Foto Evento.png', '/storage/articles/body/Foto Evento.png'],
    'absolute' => ['articles/body/Foto Evento.png', 'http://localhost/storage/articles/body/Foto Evento.png'],
    'percent-encoded' => ['articles/body/Foto Evento.png', '/storage/articles/body/Foto%20Evento.png'],
    'html-escaped ampersand' => ['articles/body/Foto&Evento.png', '/storage/articles/body/Foto&amp;Evento.png'],
    'as written by the HtmlSanitizer' => ['articles/body/a+b=c@d.png', '/storage/articles/body/a&#43;b&#61;c&#64;d.png'],
]);

test('finds the file in a body that went through the HtmlSanitizer', function () {
    $path = 'articles/body/a+b=c@d.png';
    Article::factory()->create(['body' => HtmlSanitizer::clean('<p><img src="/storage/articles/body/a+b=c@d.png"></p>')]);

    expect(StoredFiles::isReferenced($path))->toBeTrue();
});

test('does not confuse a different file whose name merely resembles the path', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');
    Document::factory()->create(['file_path' => 'documents/a.pdf.bak']);
    Event::factory()->create(['cover_image' => 'documents/outro/a.pdf']);

    expect(StoredFiles::deleteIfUnreferenced('documents/a.pdf'))->toBeTrue();
});

test('treats a stored value written with the /storage prefix as a reference to the same file', function (string $stored) {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');
    Document::factory()->create(['file_path' => $stored]);

    expect(StoredFiles::deleteIfUnreferenced('documents/a.pdf'))->toBeFalse();
    Storage::disk('public')->assertExists('documents/a.pdf');
})->with(['storage/documents/a.pdf', '/storage/documents/a.pdf']);

test('accepts the /storage prefix on the path it is asked to delete', function (string $path) {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');

    expect(StoredFiles::deleteIfUnreferenced($path))->toBeTrue();
    Storage::disk('public')->assertMissing('documents/a.pdf');
})->with(['/storage/documents/a.pdf', 'storage/documents/a.pdf']);

test('ignores empty values and files that do not exist without throwing', function (?string $path) {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');

    expect(StoredFiles::deleteIfUnreferenced($path))->toBeFalse();
    Storage::disk('public')->assertExists('documents/a.pdf');
})->with([
    'null' => null,
    'empty string' => '',
    'whitespace only' => '   ',
    'missing file' => 'documents/nao-existe.pdf',
    'directory' => 'documents',
]);

test('ignores external URLs even when the same path exists on the disk', function (string $url) {
    Storage::fake('public');
    Storage::disk('public')->put('exemplo.com/foto.jpg', 'imagem');

    expect(StoredFiles::deleteIfUnreferenced($url))->toBeFalse();
    Storage::disk('public')->assertExists('exemplo.com/foto.jpg');
})->with([
    'https' => 'https://exemplo.com/foto.jpg',
    'http' => 'http://exemplo.com/foto.jpg',
    'uppercase scheme' => 'HTTPS://exemplo.com/foto.jpg',
    'protocol-relative' => '//exemplo.com/foto.jpg',
    'own storage URL' => 'http://localhost/storage/exemplo.com/foto.jpg',
]);

test('never deletes outside the public disk', function (string $path) {
    Storage::fake('public');
    $diskRoot = rtrim(Storage::disk('public')->path(''), '/\\');
    $outside = dirname($diskRoot).DIRECTORY_SEPARATOR.'stored-files-outside.txt';
    file_put_contents($outside, 'não pode ser apagado');

    try {
        $deleted = StoredFiles::deleteIfUnreferenced(str_replace('{absolute}', $outside, $path));

        expect($deleted)->toBeFalse()
            ->and(file_exists($outside))->toBeTrue();
    } finally {
        @unlink($outside);
    }
})->with([
    'parent directory' => '../stored-files-outside.txt',
    'nested traversal' => 'documents/../../stored-files-outside.txt',
    'traversal after the storage prefix' => '/storage/../stored-files-outside.txt',
    'traversal after the relative storage prefix' => 'storage/../stored-files-outside.txt',
    'backslash traversal' => '..\\stored-files-outside.txt',
    'absolute path of the file itself' => '{absolute}',
    'unix absolute path' => '/etc/passwd',
    'drive letter' => 'C:/Windows/win.ini',
    'dot segment' => './documents/a.pdf',
    'double slash' => 'documents//a.pdf',
    'trailing slash' => 'documents/',
    'null byte' => "documents/a.pdf\0.txt",
    'control character' => "documents/a\n.pdf",
    'data URI' => 'data:text/html;base64,PHNjcmlwdD4=',
    'javascript URI' => 'javascript:alert(1)',
]);

test('does not delete a file just because of surrounding whitespace in the path', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');

    expect(StoredFiles::deleteIfUnreferenced(' documents/a.pdf'))->toBeFalse()
        ->and(StoredFiles::deleteIfUnreferenced("documents/a.pdf\n"))->toBeFalse();
    Storage::disk('public')->assertExists('documents/a.pdf');
});

test('treats paths that are not valid disk paths as referenced so nobody deletes them by mistake', function (string $path) {
    expect(StoredFiles::isReferenced($path))->toBeTrue();
})->with(['', '../.env', '/etc/passwd', 'https://exemplo.com/foto.jpg']);

test('replace deletes the old file when it ends up unreferenced', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/antigo.pdf', 'antigo');
    Storage::disk('public')->put('documents/novo.pdf', 'novo');
    $document = Document::factory()->create(['file_path' => 'documents/antigo.pdf']);

    $document->update(['file_path' => 'documents/novo.pdf']);
    StoredFiles::replace('documents/antigo.pdf', 'documents/novo.pdf');

    Storage::disk('public')->assertMissing('documents/antigo.pdf');
    Storage::disk('public')->assertExists('documents/novo.pdf');
});

test('replace keeps the old file while another record still uses it', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/antigo.pdf', 'antigo');
    $document = Document::factory()->create(['file_path' => 'documents/antigo.pdf']);
    Event::factory()->create(['file_path' => 'documents/antigo.pdf']);

    $document->update(['file_path' => 'documents/novo.pdf']);
    StoredFiles::replace('documents/antigo.pdf', 'documents/novo.pdf');

    Storage::disk('public')->assertExists('documents/antigo.pdf');
});

test('replace does nothing when the path did not change, even written with another prefix', function () {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');

    StoredFiles::replace('documents/a.pdf', 'documents/a.pdf');
    StoredFiles::replace('documents/a.pdf', '/storage/documents/a.pdf');
    StoredFiles::replace(null, 'documents/a.pdf');

    Storage::disk('public')->assertExists('documents/a.pdf');
});

test('replace deletes the old file when the new value is empty', function (?string $newPath) {
    Storage::fake('public');
    Storage::disk('public')->put('documents/a.pdf', 'conteúdo');

    StoredFiles::replace('documents/a.pdf', $newPath);

    Storage::disk('public')->assertMissing('documents/a.pdf');
})->with(['null' => null, 'empty string' => '']);

test('every column that looks like a file is registered in StoredFiles or explicitly ignored', function () {
    $known = [...registeredStoredFileColumns(), ...array_keys(ignoredStoredFileColumns())];
    $unknown = [];

    foreach (Schema::getTables() as $table) {
        foreach (Schema::getColumns($table['name']) as $column) {
            $name = "{$table['name']}.{$column['name']}";

            if (looksLikeStoredFileColumn($column['name']) && ! in_array($name, $known, true)) {
                $unknown[] = $name;
            }
        }
    }

    expect($unknown)->toBe([]);
});

test('every registered and ignored column exists in the schema', function () {
    $missing = collect([...registeredStoredFileColumns(), ...array_keys(ignoredStoredFileColumns())])
        ->reject(function (string $name): bool {
            [$table, $column] = explode('.', $name);

            return Schema::hasColumn($table, $column);
        })
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('lists the storage files an HTML references, relative to the public disk and without repeats', function () {
    config(['app.url' => 'http://localhost']);
    $html = '<p>x</p><img src="/storage/articles/body/a.png" style="width: 50%">'
        .'<a href="http://localhost/storage/documents/r%C3%A9sum%C3%A9.pdf?download=1">pdf</a>'
        .'<img src=\'/storage/articles/body/a.png\'>';

    expect(StoredFiles::pathsInHtml($html))->toBe(['articles/body/a.png', 'documents/résumé.pdf']);
});

test('ignores other hosts, other directories and unsafe paths when listing the files of an HTML', function (?string $html) {
    config(['app.url' => 'http://localhost']);

    expect(StoredFiles::pathsInHtml($html))->toBe([]);
})->with([
    'other host' => '<img src="https://outro.exemplo.gov.br/storage/articles/body/a.png">',
    'other directory' => '<img src="/imagens/a.png">',
    'traversal' => '<img src="/storage/../../.env">',
    'encoded traversal' => '<img src="/storage/%2e%2e/%2e%2e/.env">',
    'plain text, not an attribute' => '<p>/storage/articles/body/a.png</p>',
    'empty' => '',
    'null' => null,
]);

test('replaceInHtml deletes the images the old HTML had and the new one dropped, unless another record uses them', function () {
    Storage::fake('public');
    config(['app.url' => 'http://localhost']);

    foreach (['keep', 'drop', 'shared'] as $name) {
        Storage::disk('public')->put("articles/body/{$name}.png", 'x');
    }

    Article::factory()->create(['body' => '<img src="/storage/articles/body/shared.png">']);

    $old = '<img src="/storage/articles/body/keep.png"><img src="/storage/articles/body/drop.png"><img src="/storage/articles/body/shared.png">';
    $new = '<img src="/storage/articles/body/keep.png">';

    StoredFiles::replaceInHtml($old, $new);

    Storage::disk('public')->assertExists('articles/body/keep.png');
    Storage::disk('public')->assertMissing('articles/body/drop.png');
    Storage::disk('public')->assertExists('articles/body/shared.png');
});

test('replaceInHtml without a new HTML clears every image of a deleted record', function () {
    Storage::fake('public');
    config(['app.url' => 'http://localhost']);
    Storage::disk('public')->put('articles/body/one.png', 'x');
    Storage::disk('public')->put('articles/body/two.png', 'x');

    StoredFiles::replaceInHtml('<img src="/storage/articles/body/one.png"><img src="/storage/articles/body/two.png">', null);

    Storage::disk('public')->assertMissing('articles/body/one.png');
    Storage::disk('public')->assertMissing('articles/body/two.png');
});
