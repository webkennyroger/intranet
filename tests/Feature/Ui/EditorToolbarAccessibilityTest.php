<?php

use Illuminate\Support\Facades\Blade;

// A dica dos botões da toolbar é desenhada via CSS (data-tip → ::after), que o
// leitor de tela não anuncia: o aria-label é o nome acessível deles. A
// convenção vale para qualquer controle novo da toolbar.

test('every editor control with a tooltip exposes the same text as aria-label', function () {
    $html = Blade::render('<x-editor.tiptap name="body" />');

    // Já têm texto visível próprio (bloco atual, "Copiado!", rótulo do botão),
    // então o nome acessível deles vem do conteúdo.
    $withVisibleText = ['Formato do texto', 'Copiar código', 'Formatar código'];

    preg_match_all('/<[a-z][a-z0-9-]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i', $html, $matches);
    $controls = array_filter($matches[0], fn (string $tag): bool => str_contains($tag, 'data-tip='));

    $withoutAriaLabel = array_filter($controls, function (string $tag) use ($withVisibleText): bool {
        preg_match('/\s(:?)data-tip="([^"]*)"/', $tag, $tip);

        return ! in_array($tip[2], $withVisibleText, true)
            && ! str_contains($tag, ' '.$tip[1].'aria-label="'.$tip[2].'"');
    });

    expect($controls)->not->toBeEmpty()
        ->and(array_values($withoutAriaLabel))->toBe([]);
});

test('every editor button without visible text has an aria-label', function () {
    $html = Blade::render('<x-editor.tiptap name="body" />');

    preg_match_all('/(<button\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>)(.*?)<\/button>/is', $html, $buttons, PREG_SET_ORDER);

    $unnamed = array_filter($buttons, function (array $button): bool {
        [, $tag, $content] = $button;

        $hasVisibleText = trim(strip_tags($content)) !== '' || str_contains($content, 'x-text=');

        return ! $hasVisibleText && ! preg_match('/\s:?aria-label="/', $tag);
    });

    expect($buttons)->not->toBeEmpty()
        ->and(array_column($unnamed, 1))->toBe([]);
});
