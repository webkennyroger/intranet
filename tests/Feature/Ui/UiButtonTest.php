<?php

use Illuminate\Support\Facades\Blade;

test('a submit button is disabled while Livewire is processing so a double click cannot submit twice', function () {
    expect(Blade::render('<x-ui.button type="submit">Salvar</x-ui.button>'))
        ->toContain('wire:loading.attr="disabled"');
});

test('buttons that do not submit a form are left alone', function (string $markup) {
    expect(Blade::render($markup))->not->toContain('wire:loading');
})->with([
    'plain button' => '<x-ui.button type="button">Fechar</x-ui.button>',
    'button without a type' => '<x-ui.button>Abrir</x-ui.button>',
    'link styled as a submit button' => '<x-ui.button href="/destino" type="submit">Ir</x-ui.button>',
]);

test('an explicit wire:loading.attr is not duplicated', function () {
    $html = Blade::render('<x-ui.button type="submit" wire:loading.attr="disabled">Entrar</x-ui.button>');

    expect(substr_count($html, 'wire:loading.attr'))->toBe(1);
});

test('the loading prop still disables the button during wire:loading', function () {
    expect(Blade::render('<x-ui.button :loading="true">Enviar</x-ui.button>'))
        ->toContain('wire:loading.attr="disabled"');
});
