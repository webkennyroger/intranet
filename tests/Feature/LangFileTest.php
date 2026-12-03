<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

// Guarda de lang/pt_BR.json: o arquivo só deve conter traduções que alguém pede
// (o código do app ou o próprio framework). Evita voltar a acumular o lixo do
// Jetstream/Breeze (Team, API Token, Browser Sessions...) e garante que as
// mensagens que o framework monta sozinhas continuem em português.

/**
 * Chaves que nenhum `__('...')` do app cita, mas que o framework/vendor pede em
 * runtime (por isso não aparecem num grep do código do app). Chave => motivo.
 *
 * @return array<string, string>
 */
function frameworkLangKeys(): array
{
    return [
        'Forbidden' => 'Título das views de erro do vendor (errors::403) e texto do status HTTP 403.',
        'Not Found' => 'Views de erro do vendor (errors::404).',
        'Payment Required' => 'Views de erro do vendor (errors::402).',
        'Service Unavailable' => 'Views de erro do vendor (errors::503).',
        'Too Many Requests' => 'Views de erro do vendor (errors::429), usada pelo throttle.',
        'Unauthorized' => 'Views de erro do vendor (errors::401).',
        'Server Error' => 'Views de erro do vendor (errors::500).',
        'Page Expired' => 'Views de erro do vendor (errors::419).',
        'Hello!' => 'Saudação do e-mail de notificação (notifications::email).',
        'Regards,' => 'Despedida do e-mail de notificação (notifications::email).',
        'All rights reserved.' => 'Rodapé dos e-mails (mail::message).',
        "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:" => 'Subcopy dos e-mails de notificação (notifications::email).',
        'Reset Password' => 'Assunto do e-mail de redefinição de senha (ResetPassword).',
        'You are receiving this email because we received a password reset request for your account.' => 'Corpo do e-mail ResetPassword.',
        'This password reset link will expire in :count minutes.' => 'Corpo do e-mail ResetPassword.',
        'If you did not request a password reset, no further action is required.' => 'Corpo do e-mail ResetPassword.',
        'Verify Email Address' => 'Assunto do e-mail de verificação (VerifyEmail).',
        'Please click the button below to verify your email address.' => 'Corpo do e-mail VerifyEmail.',
        'If you did not create an account, no further action is required.' => 'Corpo do e-mail VerifyEmail.',
        'This action is unauthorized.' => 'Mensagem de AuthorizationException (Gate/policies).',
        'The given data was invalid.' => 'Mensagem de ValidationException sem erros.',
        '(and :count more error)' => 'ValidationException::summarize monta a chave dinamicamente: "(and :count more $pluralized)".',
        '(and :count more errors)' => 'ValidationException::summarize monta a chave dinamicamente: "(and :count more $pluralized)".',
    ];
}

/**
 * @return array<string, string>
 */
function ptBrJsonStrings(): array
{
    return json_decode(file_get_contents(lang_path('pt_BR.json')), true, flags: JSON_THROW_ON_ERROR);
}

test('lang/pt_BR.json is valid JSON and every key has a non-empty string value', function () {
    $translations = ptBrJsonStrings();

    expect($translations)->not->toBeEmpty();

    foreach ($translations as $key => $value) {
        expect($value)->toBeString()->not->toBeEmpty("A tradução de \"{$key}\" está vazia.");
    }

    expect(file_get_contents(lang_path('pt_BR.json')))->toEndWith("}\n");
});

test('error pages of the framework and the app render in Portuguese', function (int $status, string $text) {
    Route::get('/teste-de-erro/{status}', fn (int $status) => abort($status));

    // O 419 em requisição web comum redireciona ao login; o cliente Livewire recebe a página.
    $this->withHeaders(['X-Livewire' => '1'])->get("/teste-de-erro/{$status}")
        ->assertStatus($status)
        ->assertSee($text);
})->with([
    '401' => [401, 'Não autorizado'],
    '402' => [402, 'Pagamento necessário'],
    '403' => [403, 'Acesso negado'],
    '404' => [404, 'Página não encontrada'],
    '419' => [419, 'Sessão expirada'],
    '429' => [429, 'Muitas solicitações'],
    '500' => [500, 'Erro no servidor'],
    '503' => [503, 'Serviço indisponível'],
]);

test('pagination links render in Portuguese', function () {
    $paginator = new LengthAwarePaginator(range(1, 15), 40, 15, 1, ['path' => '/']);

    $html = (string) $paginator->links();

    expect($html)
        ->toContain('Mostrando')
        ->toContain('até')
        ->toContain('resultados')
        ->toContain('Próximo')
        ->not->toContain('Showing')
        ->not->toContain('results');
});

test('framework messages built at runtime stay translated', function () {
    expect(__('This action is unauthorized.'))->toBe('Esta ação não é autorizada.')
        ->and(__('The given data was invalid.'))->toBe('Os dados fornecidos são inválidos.')
        ->and(__('(and :count more errors)', ['count' => 3]))->toBe('(e mais 3 erros)');
});

test('every key left in lang/pt_BR.json is used by the app or listed as a framework key', function () {
    $keys = array_keys(ptBrJsonStrings());
    $frameworkKeys = array_keys(frameworkLangKeys());

    // Uma exceção que saiu do arquivo é lixo na lista de exceções.
    expect(array_values(array_diff($frameworkKeys, $keys)))->toBe([]);

    $source = '';
    foreach (['app', 'resources', 'routes', 'config', 'database'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (preg_match('/\.(php|js)$/', $file->getFilename())) {
                $source .= "\n".file_get_contents($file->getPathname());
            }
        }
    }

    // Normaliza aspas escapadas e quebras de linha para achar chaves como "It's ...".
    $source = str_replace(["\\'", '\\"', '\\n', "\r\n"], ["'", '"', "\n", "\n"], $source);

    $unused = array_values(array_filter($keys, fn (string $key) => ! in_array($key, $frameworkKeys, true)
        && ! str_contains($source, "'{$key}'")
        && ! str_contains($source, "\"{$key}\"")));

    expect($unused)->toBe([], 'Chaves órfãs em lang/pt_BR.json (remova-as ou liste-as em frameworkLangKeys()).');
});
