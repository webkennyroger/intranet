<?php

use Illuminate\Support\Facades\Blade;

test('the button component renders its slot inside a button element', function () {
    $html = Blade::render('<x-ui.button>Salvar</x-ui.button>');

    expect($html)->toContain('Salvar')
        ->and($html)->toContain('<button')
        ->and($html)->toContain('</button>');
});

test('the input component renders a label bound to the field with the given name', function () {
    $html = Blade::render('<x-ui.input label="Nome" name="name" />');

    expect($html)->toContain('Nome')
        ->and($html)->toContain('<label')
        ->and($html)->toContain('<input')
        ->and($html)->toContain('name="name"')
        // O label aponta para o id do campo (acessibilidade): o mesmo id aparece nos dois.
        ->and($html)->toMatch('/<label for="(campo-[\w-]+)".*?<input\s+id="\1"/s');
});

test('the modal component renders its named slot content', function () {
    $html = Blade::render('<x-ui.modal name="demo"><x-slot:header>Título</x-slot:header> Corpo</x-ui.modal>');

    // Verify both header and body content are present and in correct order
    expect($html)->toContain('Título')
        ->and($html)->toContain('Corpo')
        ->and(strpos($html, 'Título'))->toBeLessThan(strpos($html, 'Corpo'))
        // É um diálogo identificado pelo nome, aberto/fechado pelos eventos desse nome.
        ->and($html)->toContain('role="dialog"')
        ->and($html)->toContain('modal-demo-title');
});

test('the data-table component renders its header and body slots', function () {
    $html = Blade::render('<x-ui.data-table><x-slot:header><th>Nome</th></x-slot:header><tr><td>Ana</td></tr></x-ui.data-table>');

    expect($html)->toContain('Nome')->toContain('Ana')
        ->and($html)->toContain('<thead>')
        ->and($html)->toContain('<tbody')
        // O cabeçalho fica no <thead> e a linha no <tbody>, nessa ordem.
        ->and(strpos($html, '<th>Nome</th>'))->toBeLessThan(strpos($html, '<td>Ana</td>'));
});
