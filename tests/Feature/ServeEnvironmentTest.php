<?php

use Illuminate\Foundation\Console\ServeCommand;

/**
 * Pergunta ao próprio "artisan serve" se ele repassa a variável ao servidor embutido do PHP
 * (o método é protegido; é ele quem decide o ambiente do processo filho).
 */
function serveKeepsEnvironmentVariable(string $name): bool
{
    $decide = new ReflectionMethod(ServeCommand::class, 'shouldPassThroughEnvironmentVariable');

    return $decide->invoke(new ServeCommand, $name);
}

test('the dev server keeps the variables that tell PHP where to store upload temp files', function (string $name) {
    expect(serveKeepsEnvironmentVariable($name))->toBeTrue();
})->with(['TEMP', 'TMP', 'TMPDIR', 'USERPROFILE']);

test('the dev server still drops other variables, such as credentials, from its environment', function (string $name) {
    expect(serveKeepsEnvironmentVariable($name))->toBeFalse();
})->with(['KEYCLOAK_CLIENT_SECRET', 'APP_KEY', 'DB_PASSWORD']);
