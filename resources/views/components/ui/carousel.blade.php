{{--
    Carrossel de imagens com autoplay opcional, setas de navegação e
    indicadores (dots). Aceita uma lista "items" (image/caption) ou um
    slot customizado, cujos filhos diretos são os slides (usado na Início:
    Últimas Notícias, Agenda & Eventos e Galeria Multimídia).
    O slide visível é o do estado "active" do Alpine; os demais ficam com a
    classe "hidden", aplicada direto no DOM. Como o Livewire, ao re-renderizar a
    página (ex.: curtir um item da Início), restaura o atributo class de cada
    slide no morph — o que faria TODOS aparecerem —, um MutationObserver
    reaplica o slide ativo na hora (antes de o navegador pintar), e também
    cobre slides adicionados ou removidos pelo morph.
--}}
@props([
    'items' => [],
    'autoplay' => false,
    'interval' => 5000,
    'showControls' => true,
])

@php
    $intervalMs = max(1000, (int) $interval);
@endphp

<div
    x-data="{
        active: 0,
        count: 0,
        navTop: 0,
        timer: null,
        observer: null,
        init() {
            this.update()
            this.play()
            this.observer = new MutationObserver((records) => {
                if (records.some((record) => record.target === this.$refs.track || record.target.parentNode === this.$refs.track)) {
                    this.update()
                }
            })
            this.observer.observe(this.$refs.track, { childList: true, attributes: true, attributeFilter: ['class'], subtree: true })
        },
        destroy() {
            this.stop()
            this.observer?.disconnect()
        },
        play() {
            @if($autoplay)
            this.stop()
            this.timer = setInterval(() => this.next(), {{ $intervalMs }})
            @endif
        },
        stop() {
            if (this.timer) {
                clearInterval(this.timer)
                this.timer = null
            }
        },
        update() {
            const slides = Array.from(this.$refs.track.children)
            this.count = slides.length
            if (this.active >= this.count) {
                this.active = 0
            }
            slides.forEach((el, i) => {
                el.classList.toggle('hidden', i !== this.active)
            })
            this.measureNavTop()
        },
        measureNavTop() {
            // As setas ficam centralizadas na altura da(s) imagem(ns) do
            // slide ativo, não do bloco inteiro — senão, num slide com
            // legenda/texto abaixo da imagem (ex. galeria), elas desciam
            // pra perto do rodapé em vez de ficarem na faixa da imagem.
            const slide = this.$refs.track.children[this.active];
            const img = slide?.querySelector('img');
            this.navTop = img ? (img.offsetTop + img.offsetHeight / 2) : ((slide?.offsetHeight ?? 0) / 2);
        },
        next() {
            if (this.count < 2) return
            this.active = (this.active + 1) % this.count
            this.update()
        },
        prev() {
            if (this.count < 2) return
            this.active = (this.active - 1 + this.count) % this.count
            this.update()
        },
        goto(i) {
            this.active = i
            this.update()
        },
    }"
    @mouseenter="stop()"
    @mouseleave="play()"
    {{ $attributes->merge(['class' => 'relative']) }}
>
    <div class="overflow-hidden pb-6 -mb-6">
        <div x-ref="track">
            @if(count($items))
                @foreach($items as $item)
                    <div>
                        @if(!empty($item['image']))
                            <img src="{{ $item['image'] }}" alt="{{ $item['alt'] ?? $item['caption'] ?? '' }}" class="w-full h-auto">
                        @endif
                        @if(!empty($item['caption']))
                            <div class="px-4 py-2 text-center text-sm" style="color: var(--text-secondary);">
                                {{ $item['caption'] }}
                            </div>
                        @endif
                    </div>
                @endforeach
            @else
                {{ $slot }}
            @endif
        </div>
    </div>

    @if($showControls === true)
    <template x-if="count > 1">
        <button
            type="button"
            @click="prev()"
            aria-label="Slide anterior"
            class="absolute z-20 left-2 -translate-y-1/2 rounded-full p-2 shadow-lg transition-opacity hover:opacity-80"
            :style="`top: ${navTop}px; background-color: var(--bg-elevated); color: var(--text-primary); border: 1px solid var(--border-color);`"
        >
            <x-ui.icon name="chevron-left" class="w-4 h-4" />
        </button>
    </template>

    <template x-if="count > 1">
        <button
            type="button"
            @click="next()"
            aria-label="Próximo slide"
            class="absolute z-20 right-2 -translate-y-1/2 rounded-full p-2 shadow-lg transition-opacity hover:opacity-80"
            :style="`top: ${navTop}px; background-color: var(--bg-elevated); color: var(--text-primary); border: 1px solid var(--border-color);`"
        >
            <x-ui.icon name="chevron-right" class="w-4 h-4" />
        </button>
    </template>
    @endif

    @if($showControls !== false)
    <template x-if="count > 1">
        <div class="mt-3 flex justify-center gap-2">
            <template x-for="i in count" :key="i">
                <button
                    type="button"
                    @click="goto(i - 1)"
                    :aria-label="`Ir para o slide ${i}`"
                    :aria-current="active === (i - 1) ? 'true' : null"
                    class="h-2 w-2 rounded-full transition-all duration-200"
                    :class="active === (i - 1) ? 'w-4 bg-emerald-500' : ''"
                    :style="active === (i - 1) ? '' : 'background-color: var(--border-color);'"
                ></button>
            </template>
        </div>
    </template>
    @endif
</div>
