{{--
    Área de texto multilinha (label + textarea + erro/hint), seguindo o mesmo
    padrão visual do <x-ui.input>. Usado no campo Descrição dos formulários
    do admin (Documentos, Eventos, Fotos, Capacitações e Vídeos).
    O erro de validação aparece sozinho, igual ao <x-ui.input>: sem a prop
    "error", mostra o primeiro erro do campo em $errors (nome vindo do
    wire:model ou do atributo "name"); a prop explícita tem prioridade.
--}}
@props([
    'label' => null,
    'error' => null,
    'hint' => null,
    'rows' => 4,
])

@php
    $fieldName = $attributes->wire('model')->value() ?: $attributes->get('name');
    $error ??= ($fieldName && isset($errors)) ? $errors->first($fieldName) : null;
    $errorId = ($attributes->get('id') ?: 'field-'.($fieldName ? preg_replace('/[^A-Za-z0-9_-]+/', '-', $fieldName) : Str::random(8))).'-error';
    // id do campo: liga o <label for> ao textarea (nome acessível + clique no rótulo foca o campo)
    $fieldId = $attributes->get('id') ?: 'campo-'.Str::uuid();
@endphp

<div class="space-y-1.5">
    @if($label)
        <label for="{{ $fieldId }}" class="block text-sm font-medium" style="color: var(--text-secondary);">
            {{ $label }}
        </label>
    @endif

    <textarea
        rows="{{ $rows }}"
        {{ $attributes->merge([
            'id' => $fieldId,
            'class' => 'w-full rounded-xl focus:outline-none focus:ring-2 focus:ring-(--focus-ring)/40 focus:border-(--focus-ring) transition-all duration-200 px-4 py-2.5 text-sm resize-y ' .
                ($error ? 'border-red-500/50 focus:ring-red-500/40' : ''),
            ...($error ? ['aria-invalid' => 'true', 'aria-describedby' => $errorId] : []),
        ]) }}
        style="background-color: var(--bg-input); border: 1px solid {{ $error ? 'rgba(239, 68, 68, 0.5)' : 'var(--border-color)' }}; color: var(--text-primary);"
    >{{ $slot }}</textarea>

    @if($error)
        <p id="{{ $errorId }}" role="alert" class="text-xs text-red-600 dark:text-red-400 mt-1.5">{{ $error }}</p>
    @elseif($hint)
        <p class="text-xs mt-1.5" style="color: var(--text-muted);">{{ $hint }}</p>
    @endif
</div>
