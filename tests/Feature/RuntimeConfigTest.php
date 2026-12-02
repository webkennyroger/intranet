<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

// Configurações do projeto cujo efeito só aparece em tempo de execução: o
// limite dos uploads temporários do Livewire (config/livewire.php) e os
// PRAGMAs do SQLite (config/database.php).

test('livewire accepts temporary uploads up to the largest form limit', function () {
    // O anexo de evento aceita até 50 MB; o padrão do Livewire (12 MB) barrava
    // o arquivo antes de o formulário validar. Em testes o upload temporário
    // vai para o disco "tmp-for-tests", que precisa ser fake.
    Storage::fake('tmp-for-tests');
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(10), absolute: false);

    $this->post($url, ['files' => [UploadedFile::fake()->create('programacao.pdf', 51200)]])
        ->assertOk()
        ->assertJsonCount(1, 'paths');
});

test('a rejected temporary upload answers with a JSON 422 that the Livewire client can read, not a redirect', function () {
    // A regra de JSON do bootstrap/app.php substitui a padrão do Laravel: sem
    // expectsJson() nela, a validação que recusa o arquivo virava um 302 e o
    // upload travava sem mensagem de erro.
    Storage::fake('tmp-for-tests');
    $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(10), absolute: false);

    $this->postJson($url, ['files' => [UploadedFile::fake()->create('grande.pdf', 65537)]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('files.0');
});

test('livewire still caps temporary uploads at 64 MB', function () {
    $validate = fn (int $kilobytes): bool => Validator::make(
        ['files' => [UploadedFile::fake()->create('anexo.pdf', $kilobytes)]],
        ['files.*' => FileUploadConfiguration::rules()],
    )->passes();

    expect($validate(65536))->toBeTrue()
        ->and($validate(65537))->toBeFalse();
});

test('the sqlite connection waits for locks and uses WAL with normal synchronous', function () {
    $file = tempnam(sys_get_temp_dir(), 'sqlite-');
    config(['database.connections.sqlite_file' => [...config('database.connections.sqlite'), 'database' => $file]]);

    try {
        $connection = DB::connection('sqlite_file');

        expect($connection->scalar('pragma journal_mode'))->toBe('wal')
            ->and($connection->scalar('pragma busy_timeout'))->toBe(5000)
            ->and($connection->scalar('pragma synchronous'))->toBe(1);
    } finally {
        DB::purge('sqlite_file');

        foreach ([$file, $file.'-wal', $file.'-shm'] as $path) {
            @unlink($path);
        }
    }
});
