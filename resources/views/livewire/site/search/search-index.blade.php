{{--
    Tela de Busca do site (formulário do cabeçalho). Procura o termo nos
    conteúdos publicados — Mural, Notícias, SOS DPEMT, Documentos, Eventos,
    Capacitações e Fórum — e lista até 5 resultados por grupo, cada um com
    link para o item (ou para a página do módulo) e um "Ver tudo" do módulo.
    Os grupos sem resultado não aparecem.
--}}
<div class="mx-auto space-y-4">
    <!-- Cabeçalho da página -->
    <x-site.page-header icon="magnifying-glass" title="Busca" subtitle="Pesquise em todo o conteúdo publicado da intranet." />

    <!-- Campo de busca -->
    <form wire:submit="$refresh" role="search" aria-label="Refinar a busca" class="ui-card p-5 sm:p-6">
        <div class="flex flex-col md:flex-row md:items-center gap-3">
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-sm text-slate-400 dark:text-(--text-muted)"></i>
                <input
                    type="search"
                    name="q"
                    wire:model.live.debounce.400ms="q"
                    minlength="2"
                    maxlength="100"
                    aria-label="Termo da busca"
                    placeholder="Buscar na intranet..."
                    class="w-full rounded-full pl-11 pr-4 py-3 text-sm border border-slate-200 dark:border-(--border-color) bg-slate-50 dark:bg-(--bg-hover) dark:text-(--text-primary) focus:bg-white dark:focus:bg-(--bg-input) focus:outline-none focus:ring-2 focus:ring-(--focus-ring)/40 focus:border-(--focus-ring) transition-all duration-200"
                />
            </div>
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-full px-6 py-3 text-sm font-bold text-white shadow-sm hover:brightness-110 active:brightness-95 transition shrink-0" style="background-color: var(--brand-primary, #0C4A34);">
                <i class="fa-solid fa-magnifying-glass text-xs"></i>
                <span>Buscar</span>
            </button>
        </div>
    </form>

    {{-- Resultados — "polite" para o leitor de tela avisar quando a lista muda
         enquanto a pessoa digita. --}}
    <div class="space-y-4" aria-live="polite">
        @if (! $searchable)
            <!-- Dica: termo curto demais, nada foi consultado -->
            <div class="ui-card p-12 text-center text-slate-500 dark:text-(--text-secondary)">
                <i class="fa-solid fa-magnifying-glass text-3xl text-slate-300 dark:text-(--text-muted) mb-3"></i>
                <p>Digite pelo menos 2 caracteres para buscar no Mural, Notícias, SOS DPEMT, Documentos, Eventos, Capacitações e Fórum.</p>
            </div>
        @elseif ($groups->isEmpty())
            <!-- Estado vazio -->
            <div class="ui-card p-12 text-center text-slate-500 dark:text-(--text-secondary)">
                <i class="fa-regular fa-folder-open text-3xl text-slate-300 dark:text-(--text-muted) mb-3"></i>
                <p>Nenhum resultado encontrado para “{{ $term }}”.</p>
                <p class="text-sm mt-1">Confira a grafia ou tente outras palavras.</p>
            </div>
        @else
            @foreach ($groups as $group)
                <section class="ui-card overflow-hidden" wire:key="search-group-{{ $group['key'] }}" aria-labelledby="search-group-{{ $group['key'] }}">
                    <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 dark:border-(--border-color)">
                        <h2 id="search-group-{{ $group['key'] }}" class="font-black text-sm uppercase tracking-tight flex items-center gap-2" style="color: var(--text-primary);">
                            <i class="fa-solid fa-{{ $group['icon'] }}" style="color: var(--brand-primary-dark, var(--brand-primary));"></i>
                            {{ $group['label'] }}
                        </h2>
                        <a href="{{ $group['url'] }}" class="inline-flex items-center gap-1 text-xs font-bold whitespace-nowrap hover:underline" style="color: var(--brand-primary-dark, var(--brand-primary));">
                            Ver tudo em {{ $group['label'] }} <i class="fa-solid fa-arrow-right text-[10px]"></i>
                        </a>
                    </div>

                    <ul class="divide-y divide-slate-100 dark:divide-(--border-color)">
                        @foreach ($group['items'] as $item)
                            <li wire:key="search-{{ $group['key'] }}-{{ $item['id'] }}">
                                <a href="{{ $item['url'] }}" class="block px-5 py-3 transition hover:bg-slate-50 dark:hover:bg-(--bg-hover)">
                                    <span class="block text-sm font-bold text-slate-800 dark:text-(--text-primary)">{{ $item['title'] }}</span>
                                    @if ($item['meta'] !== '')
                                        <span class="block text-xs text-slate-400 dark:text-(--text-muted)">{{ $item['meta'] }}</span>
                                    @endif
                                    @if ($item['snippet'])
                                        <p class="mt-1 text-sm text-slate-600 dark:text-(--text-secondary) line-clamp-2">{{ $item['snippet'] }}</p>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>
</div>
