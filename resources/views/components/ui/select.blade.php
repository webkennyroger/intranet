{{--
    Select nativo estilizado (label + <select> + erro/hint), usado nos
    formulários do admin (ex.: papel do usuário, pasta do documento) e nos
    filtros de período das listas. As opções vêm como <option> no slot, não pela
    prop "options" (que fica disponível mas não é usada hoje).
    O erro de validação aparece sozinho, igual ao <x-ui.input>: sem a prop
    "error", mostra o primeiro erro do campo em $errors (nome vindo do
    wire:model ou do atributo "name"); a prop explícita tem prioridade.
--}}
@props([
    'label' => null,
    'error' => null,
    'hint' => null,
    'options' => [],
    'placeholder' => 'Selecione...',
])

@php
    $fieldName = $attributes->wire('model')->value() ?: $attributes->get('name');
    $error ??= ($fieldName && isset($errors)) ? $errors->first($fieldName) : null;
    $errorId = ($attributes->get('id') ?: 'field-'.($fieldName ? preg_replace('/[^A-Za-z0-9_-]+/', '-', $fieldName) : Str::random(8))).'-error';
    // id do campo: liga o <label for> ao select (nome acessível + clique no rótulo foca o campo)
    $fieldId = $attributes->get('id') ?: 'campo-'.Str::uuid();
@endphp

<div class="space-y-1.5">
    @if($label)
        <label for="{{ $fieldId }}" class="block text-sm font-medium" style="color: var(--text-secondary);">
            {{ $label }}
        </label>
    @endif

    <select
        {{ $attributes->merge([
            'id' => $fieldId,
            'class' => 'w-full rounded-xl focus:outline-none focus:ring-2 focus:ring-(--focus-ring)/40 focus:border-(--focus-ring) transition-all duration-200 px-4 py-2.5 text-sm appearance-none ' .
                ($error ? 'border-red-500/50 focus:ring-red-500/40' : ''),
            ...($error ? ['aria-invalid' => 'true', 'aria-describedby' => $errorId] : []),
        ]) }}
        style="background-color: var(--bg-input); border: 1px solid {{ $error ? 'rgba(239, 68, 68, 0.5)' : 'var(--border-color)' }}; color: var(--text-primary);"
    >
        @if($placeholder)
            <option value="" style="color: var(--text-muted);">{{ $placeholder }}</option>
        @endif
        {{ $slot }}
    </select>

    @if($error)
        <p id="{{ $errorId }}" role="alert" class="text-xs text-red-600 dark:text-red-400 mt-1.5">{{ $error }}</p>
    @elseif($hint)
        <p class="text-xs mt-1.5" style="color: var(--text-muted);">{{ $hint }}</p>
    @endif
</div>
