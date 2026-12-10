{{--
    Tela de Aniversariantes.
    Mostra só o banner comemorativo do mês, cadastrado no admin (não há lista
    de pessoas). O seletor de meses, logo abaixo do cabeçalho, troca o mês
    exibido; abre no mês atual.
--}}
<div class="space-y-4">
    <!-- Cabeçalho da página -->
    <x-site.page-header icon="cake-candles" title="Aniversariantes" :subtitle="'Aniversariantes de '.$monthName.'.'" />

    <!-- Seletor de meses -->
    <nav class="ui-card p-3" aria-label="Escolher o mês dos aniversariantes">
        <div class="grid grid-cols-4 sm:grid-cols-6 lg:grid-cols-12 gap-2">
            @foreach ($monthNames as $number => $name)
                <button type="button" wire:key="birthday-month-{{ $number }}" wire:click="selectMonth({{ $number }})"
                    title="{{ $name }}" aria-label="{{ $name }}"
                    @if ($number === $selectedMonth) aria-pressed="true" @else aria-pressed="false" @endif
                    @if ($number === $today->month) aria-current="date" @endif
                    class="rounded-full px-3 py-2 text-xs font-bold transition hover:brightness-95 {{ $number === $today->month && $number !== $selectedMonth ? 'ring-1 ring-(--brand-text)' : '' }}"
                    @if ($number === $selectedMonth)
                        style="background-color: var(--brand-primary, #0C4A34); color: #fff;"
                    @else
                        style="background-color: var(--bg-elevated); color: var(--text-secondary);"
                    @endif>
                    {{ mb_substr($name, 0, 3) }}
                </button>
            @endforeach
        </div>
    </nav>

    @if ($banner)
        <div class="ui-card overflow-hidden">
            <img src="{{ $banner->imageUrl() }}" alt="Banner de {{ $banner->monthName() }}" class="w-full h-auto" />
        </div>
    @else
        <div class="ui-card p-12 text-center text-slate-500 dark:text-(--text-secondary)">
            Nenhum banner cadastrado para este mês.
        </div>
    @endif
</div>
