{{--
    Tela de Aniversariantes.
    Mostra o banner comemorativo do mês, cadastrado no admin, e abaixo dele a
    lista dos usuários que fazem aniversário no mês (só dia e mês, nunca o ano
    nem a idade), com quem faz aniversário hoje em destaque.
--}}
<div class="space-y-4">
    <!-- Cabeçalho da página -->
    <x-site.page-header icon="cake-candles" title="Aniversariantes" :subtitle="'Aniversariantes de '.$monthName.'.'" />

    @if ($banner)
        <div class="ui-card overflow-hidden">
            <img src="{{ $banner->imageUrl() }}" alt="Banner de {{ $banner->monthName() }}" class="w-full h-auto" />
        </div>
    @else
        <div class="ui-card p-12 text-center text-slate-500 dark:text-(--text-secondary)">
            Nenhum banner cadastrado para este mês.
        </div>
    @endif

    <!-- Lista dos aniversariantes do mês -->
    <section class="ui-card overflow-hidden" aria-labelledby="birthday-list-title">
        <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 dark:border-(--border-color)">
            <h2 id="birthday-list-title" class="font-black text-sm uppercase tracking-tight flex items-center gap-2" style="color: var(--text-primary);">
                <i class="fa-solid fa-cake-candles" style="color: var(--brand-primary-dark, var(--brand-primary));"></i>
                Aniversariantes de {{ $monthName }}
            </h2>
            <span class="text-xs font-bold" style="color: var(--text-muted);">
                {{ $birthdayUsers->count() }} {{ $birthdayUsers->count() === 1 ? 'aniversariante' : 'aniversariantes' }}
            </span>
        </div>

        @if ($birthdayUsers->isEmpty())
            <p class="p-12 text-center text-slate-500 dark:text-(--text-secondary)">Nenhum aniversariante neste mês.</p>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-(--border-color)">
                @foreach ($birthdayUsers as $person)
                    @php($isToday = $person->birth_date->day === $today->day)
                    <li wire:key="birthday-user-{{ $person->id }}" class="flex items-center gap-4 px-5 py-3"
                        @if ($isToday) aria-current="date" style="background-color: color-mix(in srgb, var(--brand-primary, #0C4A34) 8%, transparent);" @endif>
                        <x-ui.avatar :name="$person->name" size="md" />
                        <div class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-slate-800 dark:text-(--text-primary)">{{ $person->name }}</span>
                            <span class="text-xs text-slate-500 dark:text-(--text-secondary)">{{ $person->birth_date->locale('pt_BR')->isoFormat('D [de] MMMM') }}</span>
                        </div>
                        @if ($isToday)
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold text-white" style="background-color: var(--brand-primary, #0C4A34);">
                                <i class="fa-solid fa-cake-candles"></i> Hoje
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
