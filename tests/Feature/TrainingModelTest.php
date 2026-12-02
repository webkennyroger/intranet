<?php

use App\Models\Training;

test('safeLinks keeps only http and https links and normalizes each one to label and url', function () {
    $training = Training::factory()->make([
        'links' => [
            ['label' => 'Perigoso', 'url' => 'javascript:alert(1)'],
            ['label' => 'Material', 'url' => 'https://cursos.exemplo.com/material'],
            ['url' => 'http://intranet.exemplo.gov.br/curso'],
            ['label' => 'Arquivo', 'url' => 'ftp://arquivos.exemplo.com/curso.pdf'],
            ['label' => 'Sem endereço'],
            'texto solto',
        ],
    ]);

    expect($training->safeLinks())->toBe([
        ['label' => 'Material', 'url' => 'https://cursos.exemplo.com/material'],
        ['label' => null, 'url' => 'http://intranet.exemplo.gov.br/curso'],
    ]);
});

test('safeLinks is empty when the training has no links at all', function () {
    expect(Training::factory()->make(['links' => null])->safeLinks())->toBe([]);
});
