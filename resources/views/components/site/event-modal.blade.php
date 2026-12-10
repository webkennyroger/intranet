{{--
    Modal com os detalhes completos de um evento (capa, data e horário, local,
    descrição, link de inscrição e anexo). Abre ao disparar o evento de window
    'open-modal' com detail "event-{id}" — usado na página Eventos (calendário e
    lista) e no carrossel da Início. Cada tela renderiza um por evento exibido.
--}}
@props(['event'])

<x-ui.modal :name="'event-'.$event->id" maxWidth="2xl">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background-color: color-mix(in srgb, {{ $event->colorHex() }} 14%, transparent);">
                <i class="fa-solid fa-calendar-days" style="color: {{ $event->colorHex() }};"></i>
            </span>
            <div>
                @if ($event->category)
                    <span class="text-[10px] font-bold uppercase tracking-wide" style="color: {{ $event->colorHex() }};">{{ $event->category->name }}</span>
                @endif
                <p class="font-black text-base leading-snug" style="color: var(--text-primary);">{{ $event->title }}</p>
            </div>
        </div>
    </x-slot:header>

    @if ($event->coverImageUrl())
        <img src="{{ $event->coverImageUrl() }}" alt="{{ $event->title }}" class="w-full h-auto rounded-xl mb-4" style="box-shadow: 0 0 0 2px color-mix(in srgb, {{ $event->colorHex() }} 25%, transparent);">
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="flex items-center gap-3 rounded-xl p-3" style="background-color: var(--bg-elevated);">
            <span class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 text-white" style="background-color: {{ $event->colorHex() }};">
                <i class="fa-solid fa-calendar-days"></i>
            </span>
            <div class="min-w-0">
                <p class="text-xs" style="color: var(--text-muted);">Data e horário</p>
                <p class="text-sm font-bold" style="color: var(--text-primary);">
                    {{ $event->starts_at->locale('pt_BR')->isoFormat('DD [de] MMMM · HH:mm') }}@if ($event->ends_at) às {{ $event->ends_at->locale('pt_BR')->isoFormat('HH:mm') }} @endif
                </p>
            </div>
        </div>
        @if ($event->location)
            <div class="flex items-center gap-3 rounded-xl p-3" style="background-color: var(--bg-elevated);">
                <span class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 text-white" style="background-color: {{ $event->colorHex() }};">
                    <i class="fa-solid fa-location-dot"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-xs" style="color: var(--text-muted);">Local</p>
                    <p class="text-sm font-bold" style="color: var(--text-primary);">{{ $event->location }}</p>
                </div>
            </div>
        @endif
    </div>

    @if ($event->description)
        <p class="text-sm leading-relaxed mt-4" style="color: var(--text-secondary);">{{ $event->description }}</p>
    @endif

    @if ($event->safeLink() || $event->file_path)
        <div class="flex flex-wrap items-center gap-3 mt-4 pt-4 border-t" style="border-color: var(--border-color);">
            @if ($event->safeLink())
                <a href="{{ $event->safeLink() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold text-white transition hover:-translate-y-0.5 hover:shadow-md" style="background-color: {{ $event->colorHex() }};">
                    <i class="fa-solid fa-pen-to-square"></i> Realizar Inscrição
                </a>
            @endif
            @if ($event->file_path)
                <a href="{{ $event->fileUrl() }}" target="_blank" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition hover:-translate-y-0.5 hover:shadow-md" style="background-color: var(--bg-elevated); color: var(--text-primary);">
                    <i class="fa-solid fa-{{ $event->fileIcon() }}"></i> Baixar anexo
                </a>
            @endif
        </div>
    @endif
</x-ui.modal>
