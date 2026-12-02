<?php

use App\Services\UploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

const UPLOAD_RULES_ALLOWED = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'txt', 'zip', 'jpg', 'jpeg', 'png'];

function uploadPasses(UploadedFile $file): bool
{
    return Validator::make(['arquivo' => $file], ['arquivo' => ['file', ...UploadRules::types(UPLOAD_RULES_ALLOWED)]])->passes();
}

test('accepts the documents the module allows, by name and by real content', function (string $name, string $mime) {
    expect(uploadPasses(UploadedFile::fake()->create($name, 10, $mime)))->toBeTrue();
})->with([
    'pdf' => ['edital.pdf', 'application/pdf'],
    'docx' => ['oficio.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xlsx' => ['planilha.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'legacy doc as msword' => ['antigo.doc', 'application/msword'],
    'legacy xls as ms-excel' => ['antigo.xls', 'application/vnd.ms-excel'],
    'plain text' => ['leia-me.txt', 'text/plain'],
    'png' => ['foto.png', 'image/png'],
    'upper case extension' => ['EDITAL.PDF', 'application/pdf'],
]);

test('accepts legacy Office files that libmagic reports as application/CDFV2', function (string $name, string $mime) {
    // O Symfony não mapeia esse tipo para extensão nenhuma: "mimes:doc,xls,ppt" recusaria o arquivo.
    expect(uploadPasses(UploadedFile::fake()->create($name, 10, $mime)))->toBeTrue();
})->with([
    'doc' => ['memorando.doc', 'application/CDFV2'],
    'xls' => ['controle.xls', 'application/CDFV2'],
    'ppt' => ['apresentacao.ppt', 'application/CDFV2'],
    'doc as ole storage' => ['memorando.doc', 'application/x-ole-storage'],
    'upper case extension' => ['MEMORANDO.DOC', 'application/CDFV2'],
]);

test('refuses files whose extension is not allowed', function (string $name, string $mime) {
    expect(uploadPasses(UploadedFile::fake()->create($name, 10, $mime)))->toBeFalse();
})->with([
    'exe' => ['instalador.exe', 'application/x-msdownload'],
    'php' => ['shell.php', 'text/x-php'],
    'php disguised as text content' => ['shell.php', 'text/plain'],
    'html' => ['pagina.html', 'text/html'],
    'svg' => ['figura.svg', 'image/svg+xml'],
    'js' => ['script.js', 'text/javascript'],
]);

test('refuses an allowed extension whose real content is something else', function (string $name, string $mime) {
    expect(uploadPasses(UploadedFile::fake()->create($name, 10, $mime)))->toBeFalse();
})->with([
    'pdf that is html' => ['edital.pdf', 'text/html'],
    'png that is a script' => ['foto.png', 'text/x-php'],
    'txt that is an executable' => ['nota.txt', 'application/x-msdownload'],
]);

test('does not extend the OLE2 tolerance to extensions that are not legacy Office', function () {
    expect(uploadPasses(UploadedFile::fake()->create('edital.pdf', 10, 'application/CDFV2')))->toBeFalse()
        ->and(uploadPasses(UploadedFile::fake()->create('oficio.docx', 10, 'application/CDFV2')))->toBeFalse();
});

test('does not accept a legacy Office extension that the module did not allow', function () {
    $rules = ['arquivo' => ['file', ...UploadRules::types(['pdf', 'png'])]];

    expect(Validator::make(['arquivo' => UploadedFile::fake()->create('antigo.doc', 10, 'application/CDFV2')], $rules)->passes())->toBeFalse();
});

test('validates every file of a list and reports the message in Portuguese', function () {
    $validator = Validator::make(
        ['arquivos' => [UploadedFile::fake()->create('ok.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('shell.php', 10, 'text/x-php')]],
        ['arquivos.*' => ['file', ...UploadRules::types(UPLOAD_RULES_ALLOWED)]],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->keys())->toBe(['arquivos.1']);
});

test('the content error names the allowed types', function () {
    $validator = Validator::make(
        ['arquivo' => UploadedFile::fake()->create('edital.pdf', 10, 'text/html')],
        ['arquivo' => ['file', ...UploadRules::types(['pdf', 'doc'])]],
    );

    expect($validator->errors()->first('arquivo'))->toContain('pdf, doc');
});

test('store keeps a real extension on the file name, using the uploaded one for legacy Office files', function (string $name, string $mime, string $extension) {
    Storage::fake('public');

    $path = UploadRules::store(UploadedFile::fake()->create($name, 10, $mime), 'documents');

    expect($path)->toStartWith('documents/')->toEndWith('.'.$extension);
    Storage::disk('public')->assertExists($path);
})->with([
    'pdf' => ['edital.pdf', 'application/pdf', 'pdf'],
    'docx' => ['oficio.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'],
    'legacy doc reported as CDFV2' => ['memorando.doc', 'application/CDFV2', 'doc'],
    'legacy xls reported as CDFV2' => ['controle.XLS', 'application/CDFV2', 'xls'],
    'legacy ppt reported as ole storage' => ['apresentacao.ppt', 'application/x-ole-storage', 'ppt'],
]);

test('store never reuses the name the user sent', function () {
    Storage::fake('public');

    $path = UploadRules::store(UploadedFile::fake()->create('../../etc/passwd.pdf', 10, 'application/pdf'), 'documents');

    expect($path)->not->toContain('passwd')->and($path)->not->toContain('..');
});
