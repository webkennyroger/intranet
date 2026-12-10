{{--
    Tela de Capacitações.
    A página abre limpa, só com as pastas (Treinamento, Curso e as que o admin
    criar) como abas compactas. Ao clicar numa aba, a grade de capacitações
    daquela pasta aparece abaixo (cards compactos com ícone na cor da pasta e
    título); clicar na mesma aba de novo fecha a lista. Os detalhes (descrição,
    carga horária, data e links de acesso) abrem num modal ao clicar no card.
--}}
<div class="mx-auto space-y-4">
    <!-- Cabeçalho da página -->
    <x-site.page-header icon="graduation-cap" title="Capacitações" subtitle="Cursos e treinamentos disponíveis para os servidores." />

    <!-- Pastas: abas compactas de seleção -->
    @if ($categories->isNotEmpty())
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ($categories as $category)
                @php $isSelected = (string) $categoryId === (string) $category->id; @endphp
                <button
                    type="button"
                    wire:key="training-folder-{{ $category->id }}"
                    wire:click="selectCategory({{ $category->id }})"
                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                    class="ui-card group flex items-center gap-3 px-4 py-3 text-left transition hover:-translate-y-0.5 hover:shadow-md {{ $isSelected ? 'shadow-md' : '' }}"
                    style="background-color: {{ $isSelected ? $category->color : 'var(--bg-card)' }};"
                >
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 transition group-hover:scale-105" style="background-color: {{ $isSelected ? 'rgba(255,255,255,0.2)' : $category->lightColor() }};">
                        <i class="fa-solid fa-{{ $category->icon }}" style="color: {{ $isSelected ? '#fff' : $category->color }};"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="font-bold text-sm block truncate {{ $isSelected ? 'text-white' : '' }}" @if (! $isSelected) style="color: var(--text-primary);" @endif>{{ $category->name }}</span>
                        <span class="text-xs block {{ $isSelected ? 'text-white/80' : '' }}" @if (! $isSelected) style="color: var(--text-muted);" @endif>{{ $category->trainings_count }} {{ $category->trainings_count === 1 ? 'capacitação' : 'capacitações' }}</span>
                    </span>
                </button>
            @endforeach
        </div>
    @endif

    {{-- Grade de capacitações — isolada num island: escolher a pasta e
         paginar só atualizam esta região. Sem pasta escolhida, não lista nada. --}}
    @island(name: 'trainings-grid', always: true)
    @if ($categoryId === '')
        <p class="text-center text-sm py-2" style="color: var(--text-muted);">Escolha uma categoria acima para ver as capacitações.</p>
    @elseif ($this->trainings->isEmpty())
        <!-- Estado vazio -->
        <div class="ui-card p-12 text-center text-slate-500 dark:text-(--text-secondary)">
            Nenhuma capacitação encontrada.
        </div>
    @else
        <!-- Grade de capacitações: cards compactos (ícone + pasta + título),
             tamanho padrão pra qualquer descrição; os detalhes completos
             (descrição, carga horária, links) abrem num modal ao clicar. -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($this->trainings as $training)
                {{-- "contents": o wrapper só carrega o wire:key (card + modal da mesma
                     capacitação) e não vira item da grade. --}}
                <div wire:key="training-card-{{ $training->id }}" class="contents">
                    @php($accent = $training->category?->color ?? 'var(--brand-primary, #0C4A34)')
                    <button
                        type="button"
                        x-on:click="window.dispatchEvent(new CustomEvent('open-modal', { detail: 'training-{{ $training->id }}' }))"
                        class="ui-card group flex flex-col overflow-hidden hover:-translate-y-0.5 hover:shadow-lg transition text-left w-full"
                    >
                        <div class="h-1.5" style="background-color: {{ $accent }};"></div>
                        <div class="p-4 flex items-start gap-3">
                            <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 transition group-hover:scale-105" style="background-color: {{ $training->category?->lightColor() ?? 'rgba(12,74,52,0.1)' }};">
                                <i class="fa-solid fa-graduation-cap text-lg" style="color: {{ $accent }};"></i>
                            </span>
                            <div class="min-w-0">
                                @if ($training->category)
                                    <span class="text-[10px] font-bold uppercase tracking-wide" style="color: {{ $accent }};">{{ $training->category->name }}</span>
                                @endif
                                <span class="font-bold text-sm text-slate-800 dark:text-(--text-primary) leading-snug line-clamp-2">{{ $training->title }}</span>
                            </div>
                        </div>
                        <div class="px-4 pb-4 flex items-center justify-end gap-1 text-[11px] font-semibold" style="color: {{ $accent }};">
                            Ver detalhes <i class="fa-solid fa-chevron-right text-[9px]"></i>
                        </div>
                    </button>

                    <x-ui.modal :name="'training-'.$training->id" maxWidth="lg">
                        <x-slot:header>
                            <div class="flex items-center gap-3">
                                <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background-color: color-mix(in srgb, {{ $accent }} 14%, transparent);">
                                    <i class="fa-solid fa-graduation-cap" style="color: {{ $accent }};"></i>
                                </span>
                                <div>
                                    @if ($training->category)
                                        <span class="text-[10px] font-bold uppercase tracking-wide" style="color: {{ $accent }};">{{ $training->category->name }}</span>
                                    @endif
                                    <p class="font-black text-base leading-snug" style="color: var(--text-primary);">{{ $training->title }}</p>
                                </div>
                            </div>
                        </x-slot:header>

                        @if ($training->workload_hours || $training->starts_at)
                            <div class="flex flex-wrap items-center gap-2 mb-4">
                                @if ($training->workload_hours)
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold" style="background-color: var(--bg-elevated); color: var(--text-secondary);">
                                        <i class="fa-solid fa-clock" style="color: {{ $accent }};"></i> {{ $training->workload_hours }}h
                                    </span>
                                @endif
                                @if ($training->starts_at)
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold" style="background-color: var(--bg-elevated); color: var(--text-secondary);">
                                        <i class="fa-solid fa-calendar-days" style="color: {{ $accent }};"></i> {{ $training->starts_at->locale('pt_BR')->isoFormat('DD/MM/YYYY') }}
                                    </span>
                                @endif
                            </div>
                        @endif

                        @if ($training->description)
                            <p class="text-sm leading-relaxed" style="color: var(--text-secondary);">{{ $training->description }}</p>
                        @endif

                        @php($links = $training->safeLinks())
                        @if (count($links))
                            <div class="mt-4 space-y-2">
                                @foreach ($links as $i => $link)
                                    <a
                                        href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" title="{{ $link['label'] ?: 'Acessar '.($i + 1) }}"
                                        class="flex items-center gap-3 rounded-xl p-3 transition hover:-translate-y-0.5 hover:shadow-md"
                                        style="background-color: var(--bg-elevated);"
                                    >
                                        <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background-color: color-mix(in srgb, {{ $accent }} 14%, transparent);">
                                            <i class="fa-solid fa-arrow-up-right-from-square text-xs" style="color: {{ $accent }};"></i>
                                        </span>
                                        <span class="flex-1 min-w-0 truncate text-sm font-bold" style="color: var(--text-primary);">{{ $link['label'] ?: (count($links) > 1 ? 'Acessar '.($i + 1) : 'Acessar treinamento') }}</span>
                                        <i class="fa-solid fa-chevron-right text-[10px] shrink-0" style="color: {{ $accent }};"></i>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </x-ui.modal>
                </div>
            @endforeach
        </div>

        <!-- Paginação -->
        <div class="pt-4">
            {{ $this->trainings->links() }}
        </div>
    @endif
    @endisland
</div>
