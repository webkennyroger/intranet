{{--
    Lightbox nativo (sem biblioteca de terceiros) pra imagens E vídeos: tela
    cheia, setas de navegação, loop, teclado (←/→/Esc) e swipe no touch.
    Inclua uma vez na página e abra disparando, de qualquer lugar (ex. um
    @click num card de foto/vídeo):

    window.dispatchEvent(new CustomEvent('open-lightbox', {
        detail: { items: [{ url: '...', name: '...', type: 'image' }, ...], index: 0 },
    }))

    "items" é a lista completa (pra setas/loop navegarem entre todas) e
    "index" é a posição inicial (a foto/vídeo em que o usuário clicou).
    "type" por item: "image" (padrão, se omitido) ou "video" — nesse caso
    "url" precisa já ser o link de embed (Video::embedUrl(), que só devolve
    URLs do YouTube/Vimeo), não a URL original. Um vídeo com "url" vazia
    (origem não embutível) mostra um aviso e, se o item trouxer "href" (a URL
    original http/https), um link para abri-lo em outra aba.
    Acessibilidade: é um role="dialog" com aria-modal; o foco entra nele,
    fica preso (x-trap) e volta ao elemento que o abriu ao fechar. Esc e as
    setas só agem com o lightbox aberto; o Esc é tratado na fase de captura
    para não fechar também um modal que esteja por baixo. O <iframe> do vídeo
    leva "title" e roda com sandbox (sem formulários, popups ou navegação do
    topo), com o mínimo que o player do YouTube/Vimeo precisa.
--}}
<div
    x-data="{
        open: false,
        items: [],
        index: 0,
        touchX: null,
        close() { this.open = false; this.items = []; },
        next() { if (this.items.length) this.index = (this.index + 1) % this.items.length; },
        prev() { if (this.items.length) this.index = (this.index - 1 + this.items.length) % this.items.length; },
        get current() { return this.items[this.index] ?? null; },
        get safeHref() { return /^https?:\/\//i.test(this.current?.href ?? '') ? this.current.href : null; },
    }"
    x-on:open-lightbox.window="open = true; items = $event.detail.items; index = $event.detail.index ?? 0;"
    x-effect="document.documentElement.style.overflow = open ? 'hidden' : ''"
    x-show="open"
    x-trap="open"
    x-cloak
    x-transition.opacity
    @keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); close(); }"
    @keydown.arrow-right.window="open && next()"
    @keydown.arrow-left.window="open && prev()"
    @touchstart="touchX = $event.touches[0].clientX"
    @touchend="
        if (touchX !== null) {
            const delta = touchX - $event.changedTouches[0].clientX;
            if (delta > 50) next();
            if (delta < -50) prev();
            touchX = null;
        }
    "
    role="dialog"
    aria-modal="true"
    aria-label="Visualizador de mídia"
    class="fixed inset-0 z-[60] flex items-center justify-center"
    style="background-color: rgba(0, 0, 0, 0.9);"
    @click="close()"
>
    <button type="button" @click.stop="close()" class="absolute right-4 top-4 w-11 h-11 rounded-full flex items-center justify-center text-white hover:bg-white/10 transition" title="Fechar" aria-label="Fechar">
        <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
    </button>

    <button type="button" x-show="items.length > 1" @click.stop="prev()" class="absolute left-2 sm:left-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full flex items-center justify-center text-white hover:bg-white/10 transition" title="Anterior" aria-label="Anterior">
        <i class="fa-solid fa-chevron-left text-xl" aria-hidden="true"></i>
    </button>

    <template x-if="current?.type === 'video'">
        <div class="w-[90vw] max-w-4xl aspect-video" @click.stop>
            <template x-if="current?.url">
                <iframe
                    :src="current.url"
                    :title="current.name || 'Vídeo'"
                    class="w-full h-full rounded-lg shadow-2xl"
                    frameborder="0"
                    allowfullscreen
                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                    sandbox="allow-scripts allow-same-origin allow-presentation"
                    referrerpolicy="strict-origin-when-cross-origin"
                ></iframe>
            </template>
            <template x-if="! current?.url">
                <div class="w-full h-full flex flex-col items-center justify-center gap-3 text-center text-white px-6">
                    <p class="text-sm">Este vídeo não pode ser exibido aqui.</p>
                    <a x-show="safeHref" :href="safeHref" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold underline">Abrir o vídeo em uma nova aba</a>
                </div>
            </template>
        </div>
    </template>
    <template x-if="current?.type !== 'video'">
        <div class="w-[90vw] h-[85vh]" @click.stop>
            <img :src="current?.url" :alt="current?.name" class="w-full h-full object-contain rounded-lg shadow-2xl" />
        </div>
    </template>

    <button type="button" x-show="items.length > 1" @click.stop="next()" class="absolute right-2 sm:right-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full flex items-center justify-center text-white hover:bg-white/10 transition" title="Próxima" aria-label="Próxima">
        <i class="fa-solid fa-chevron-right text-xl" aria-hidden="true"></i>
    </button>

    <div class="absolute bottom-4 left-1/2 -translate-x-1/2 text-white text-sm text-center px-4">
        <div x-text="current?.name"></div>
        <div class="text-xs text-white/60 mt-0.5" x-show="items.length > 1" x-text="(index + 1) + ' / ' + items.length"></div>
    </div>
</div>
