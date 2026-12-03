{{--
    Campo de texto padrão do projeto (label + input + ícone opcional + erro/hint).
    Usado nos formulários do admin (usuários, artigos, links de serviço etc.) e
    do site (login, fórum).
    O erro de validação aparece sozinho: sem a prop "error", mostra o primeiro
    erro do campo em $errors — o nome vem do wire:model (com ponto, ".live",
    ".blur"...) ou, sem ele, do atributo "name". Uma prop "error" explícita tem
    prioridade (inclusive vazia, que força "sem erro"). Com erro, o campo ganha
    borda vermelha, aria-invalid e aria-describedby apontando para a mensagem.
--}}
@props([
    'label' => null,
    'error' => null,
    'hint' => null,
    'icon' => null,
])

@php
    $fieldName = $attributes->wire('model')->value() ?: $attributes->get('name');
    $error ??= ($fieldName && isset($errors)) ? $errors->first($fieldName) : null;
    $errorId = ($attributes->get('id') ?: 'field-'.($fieldName ? preg_replace('/[^A-Za-z0-9_-]+/', '-', $fieldName) : Str::random(8))).'-error';
    // id do campo: liga o <label for> ao input (nome acessível + clique no rótulo foca o campo)
    $fieldId = $attributes->get('id') ?: 'campo-'.Str::uuid();
@endphp

<div class="space-y-1.5">
    @if($label)
        <label for="{{ $fieldId }}" class="block text-sm font-medium" style="color: var(--text-secondary);">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        @if($icon)
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <svg class="w-4 h-4" style="color: var(--text-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/>
                </svg>
            </div>
        @endif

        <input
            {{ $attributes->merge([
                'id' => $fieldId,
                'class' => 'w-full rounded-xl focus:outline-none focus:ring-2 focus:ring-(--focus-ring)/40 focus:border-(--focus-ring) transition-all duration-200 ' .
                    ($icon ? 'pl-10 pr-4 ' : 'px-4 ') .
                    'py-2.5 text-sm ' .
                    ($error ? 'border-red-500/50 focus:ring-red-500/40' : ''),
                ...($error ? ['aria-invalid' => 'true', 'aria-describedby' => $errorId] : []),
            ]) }}
            style="background-color: var(--bg-input); border: 1px solid {{ $error ? 'rgba(239, 68, 68, 0.5)' : 'var(--border-color)' }}; color: var(--text-primary);"
        />
    </div>

    @if($error)
        <p id="{{ $errorId }}" role="alert" class="text-xs text-red-600 dark:text-red-400 mt-1.5">{{ $error }}</p>
    @elseif($hint)
        <p class="text-xs mt-1.5" style="color: var(--text-muted);">{{ $hint }}</p>
    @endif
</div>
