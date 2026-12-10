{{--
    Tela de Eventos: calendário mensal navegável com os eventos publicados
    de cada dia, mais uma coluna lateral com a agenda dos próximos eventos
    e a legenda de categorias. Clicar num evento (na grade ou na agenda)
    abre um modal com os detalhes completos. Cada evento usa a cor da sua
    categoria ($event->colorHex()) — igual ao calendário admin — em vez de
    pintar tudo com a mesma cor de marca, que deixava a tela monocromática.
--}}
<div class="space-y-4">
    <!-- Cabeçalho da página -->
    <x-site.page-header icon="calendar-days" title="Eventos" subtitle="Próximos eventos da Defensoria." />

    @php($weekDays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'])

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_300px] gap-4">
        <!-- Calendário -->
        <div class="ui-card overflow-hidden">
            <!-- Navegação do mês -->
            <div class="flex items-center justify-between min-h-19 px-4 sm:px-5 border-b border-slate-100 dark:border-(--border-color)">
                <div class="flex items-center gap-3">
                    <button type="button" wire:click="previousMonth" class="w-9 h-9 inline-flex items-center justify-center rounded-full transition hover:bg-slate-100 dark:hover:bg-(--bg-hover)" style="color: var(--text-secondary);" aria-label="Mês anterior">
                        <i class="fa-solid fa-chevron-left text-xs"></i>
                    </button>
                    <h2 class="text-xl font-black capitalize tracking-tight" style="color: var(--text-primary);">{{ $monthLabel }}</h2>
                    <button type="button" wire:click="nextMonth" class="w-9 h-9 inline-flex items-center justify-center rounded-full transition hover:bg-slate-100 dark:hover:bg-(--bg-hover)" style="color: var(--text-secondary);" aria-label="Próximo mês">
                        <i class="fa-solid fa-chevron-right text-xs"></i>
                    </button>
                </div>
                <button type="button" wire:click="goToToday" class="rounded-full px-4 py-2 text-xs font-bold transition hover:brightness-95" style="border: 1.5px solid var(--brand-text, #0C4A34); color: var(--brand-text, #0C4A34);">
                    Hoje
                </button>
            </div>

            <!-- Dias da semana -->
            <div class="grid grid-cols-7 border-b border-slate-100 dark:border-(--border-color)" style="background-color: var(--bg-elevated);">
                @foreach ($weekDays as $i => $day)
                    <div class="p-2.5 text-center text-[10px] font-bold uppercase tracking-wider" style="color: {{ in_array($i, [0, 6]) ? 'var(--text-muted)' : 'var(--text-secondary)' }};">{{ $day }}</div>
                @endforeach
            </div>

            <!-- Grade do mês -->
            <div class="grid grid-cols-7">
                @foreach ($weeks as $week)
                    @foreach ($week as $day)
                        <div class="min-h-28 p-1.5 sm:p-2 border-t border-r border-slate-100 dark:border-(--border-color) nth-[7n]:border-r-0 {{ ! $day['inMonth'] ? 'bg-slate-50/60 dark:bg-black/10' : '' }}" style="{{ $day['isToday'] ? 'background-color: color-mix(in srgb, var(--brand-primary, #0C4A34) 6%, transparent);' : '' }}">
                            <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold {{ $day['isToday'] ? 'text-white' : ($day['inMonth'] ? '' : 'opacity-40') }}"
                                style="{{ $day['isToday'] ? 'background-color: var(--brand-primary, #0C4A34);' : 'color: var(--text-secondary);' }}">
                                {{ $day['date']->day }}
                            </span>
                            <div class="mt-1 space-y-1">
                                @foreach ($day['events']->take(3) as $event)
                                    <button
                                        type="button"
                                        x-on:click="window.dispatchEvent(new CustomEvent('open-modal', { detail: 'event-{{ $event->id }}' }))"
                                        class="w-full truncate rounded-md px-1.5 py-0.5 text-left text-[10px] font-semibold transition hover:brightness-95"
                                        style="background-color: color-mix(in srgb, {{ $event->colorHex() }} 15%, white); color: {{ $event->colorHex() }};"
                                        title="{{ $event->title }}"
                                    >
                                        {{ $event->title }}
                                    </button>
                                @endforeach
                                @if ($day['events']->count() > 3)
                                    <span class="block text-[10px] font-semibold px-1.5" style="color: var(--text-muted);">+{{ $day['events']->count() - 3 }} mais</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>

        <!-- Coluna lateral: agenda dos próximos eventos -->
        <div class="ui-card overflow-hidden flex flex-col">
            <div class="flex items-center min-h-19 px-4 sm:px-5 border-b border-slate-100 dark:border-(--border-color)">
                <h2 class="font-black text-sm uppercase tracking-tight section-title-line flex items-center gap-2" style="color: var(--text-primary);">
                    <i class="fa-solid fa-calendar-check" style="color: var(--brand-primary-dark, var(--brand-primary));"></i> Próximos eventos
                </h2>
            </div>

            <div class="p-4 sm:p-5 space-y-2 flex-1">
                @forelse ($upcomingEvents as $event)
                    <button
                        type="button"
                        x-on:click="window.dispatchEvent(new CustomEvent('open-modal', { detail: 'event-{{ $event->id }}' }))"
                        class="w-full text-left rounded-xl p-3 transition hover:brightness-95"
                        style="background-color: var(--bg-elevated); border-left: 3px solid {{ $event->colorHex() }};"
                    >
                        <div class="flex items-center gap-1.5 text-[11px] font-bold" style="color: {{ $event->colorHex() }};">
                            {{ $event->starts_at->locale('pt_BR')->isoFormat('DD [de] MMM · HH:mm') }}
                        </div>
                        <p class="text-sm font-bold mt-0.5 truncate" style="color: var(--text-primary);">{{ $event->title }}</p>
                    </button>
                @empty
                    <p class="text-xs" style="color: var(--text-muted);">Nenhum evento programado.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modais de detalhe de cada evento -->
    @foreach ($weeks->flatten(1)->flatMap(fn ($day) => $day['events'])->concat($upcomingEvents)->unique('id') as $event)
        <x-site.event-modal :event="$event" />
    @endforeach
</div>
