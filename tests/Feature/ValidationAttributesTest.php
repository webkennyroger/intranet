<?php

use Illuminate\Support\Facades\File;

// Sem um rótulo em lang/pt_BR/validation.php (chave "attributes"), a mensagem de
// um campo mostraria o nome da propriedade do Livewire: "O campo workloadHours é
// obrigatório". Este teste falha quando uma view ganha um campo wire:model sem
// rótulo — a menos que ele seja de filtro/seleção, que nunca passa por validação.

/**
 * @return list<string> nomes dos campos ligados com wire:model nas views dos componentes
 */
function boundFormFields(): array
{
    $fields = [];

    foreach (File::allFiles(resource_path('views/livewire')) as $view) {
        preg_match_all('/wire:model(?:\.[a-z]+)*="([A-Za-z0-9_.*]+)"/', $view->getContents(), $matches);

        foreach ($matches[1] as $field) {
            $fields[] = preg_replace('/\.\d+(?=\.|$)/', '.*', $field);
        }
    }

    return array_values(array_unique($fields));
}

test('every form field of the views has a Portuguese validation label', function () {
    $labels = array_keys(trans('validation.attributes'));

    // Filtros, buscas e seleções em lote: nunca são validados.
    $notValidated = [
        'dateFrom', 'dateTo', 'isActive', 'period', 'periodFilter', 'search', 'selected',
        'selectedPhotoIds', 'selectedProcesses', 'showTrashed', 'typeFilter', 'userFilter',
    ];

    $missing = array_values(array_filter(
        boundFormFields(),
        fn (string $field): bool => ! in_array($field, $notValidated, true)
            && ! in_array($field, $labels, true)
            && ! in_array(explode('.', $field)[0], $labels, true),
    ));

    expect($missing)->toBe([], 'Campos sem rótulo em lang/pt_BR/validation.php: '.implode(', ', $missing));
});

test('the global labels are in Portuguese for the fields that used to show a raw property name', function () {
    app()->setLocale('pt_BR');

    $validator = validator(['workloadHours' => ''], ['workloadHours' => 'required']);
    $validator->fails();

    expect($validator->errors()->first('workloadHours'))->toBe('O campo carga horária é obrigatório.');
});
