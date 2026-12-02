{{--
    Valor de um campo no detalhe do Histórico de Atividades (o "antes" e o
    "depois" de cada alteração). O que o log guarda é JSON: texto, número,
    booleano, nulo e até listas (campos personalizados do artigo, links da
    capacitação). Aqui tudo vira texto seguro para a tela: nulo, vazio e lista
    vazia viram "—", booleano vira Sim/Não, lista vira JSON legível (com rolagem
    se for grande) e texto longo é cortado, com "ver mais" para expandir.
--}}
@props([
    'value' => null,
])

@php
    $limit = 160;
    $isList = is_array($value) || is_object($value);

    $text = match (true) {
        $value === null, $value === '', $value === [] => null,
        is_bool($value) => $value ? 'Sim' : 'Não',
        $isList => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
        default => (string) $value,
    };
@endphp

@if ($text === null)
    <span {{ $attributes->merge(['class' => 'min-w-0']) }}>—</span>
@elseif ($isList)
    <pre {{ $attributes->merge(['class' => 'min-w-0 max-h-48 overflow-auto whitespace-pre-wrap break-words rounded-md bg-(--bg-elevated) px-2 py-1 font-mono text-xs']) }}>{{ $text }}</pre>
@elseif (mb_strlen($text) > $limit)
    <span x-data="{ open: false }" {{ $attributes->merge(['class' => 'min-w-0 break-words']) }}>
        <span x-show="! open">{{ \Illuminate\Support\Str::limit($text, $limit) }}</span>
        <span x-show="open" x-cloak>{{ $text }}</span>
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="text-xs font-semibold underline underline-offset-2" style="color: var(--admin-primary);" x-text="open ? 'ver menos' : 'ver mais'">ver mais</button>
    </span>
@else
    <span {{ $attributes->merge(['class' => 'min-w-0 break-words']) }}>{{ $text }}</span>
@endif
