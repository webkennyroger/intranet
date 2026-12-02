<?php

// Qual slide aparece, o MutationObserver que o mantém depois do morph do
// Livewire e o autoplay rodam no navegador (ver HomeCarouselAfterLikeTest, em
// tests/Browser); aqui fica o que o servidor entrega.

test('the carousel renders each slot child as a slide inside the track', function () {
    $this->blade('<x-ui.carousel><div>Slide A</div><div>Slide B</div></x-ui.carousel>')
        ->assertSeeHtmlInOrder(['x-ref="track"', '<div>Slide A</div>', '<div>Slide B</div>']);
});

test('the carousel renders the image and caption of each item', function () {
    $this->blade('<x-ui.carousel :items="[[\'image\' => \'/a.jpg\', \'caption\' => \'Legenda A\'], [\'image\' => \'/b.jpg\', \'alt\' => \'Texto alternativo B\']]" />')
        ->assertSeeHtml('<img src="/a.jpg" alt="Legenda A" class="w-full h-auto">')
        ->assertSeeHtml('<img src="/b.jpg" alt="Texto alternativo B" class="w-full h-auto">')
        ->assertSee('Legenda A');
});

test('the carousel navigation controls have accessible names in Portuguese', function () {
    $this->blade('<x-ui.carousel><div>Slide A</div><div>Slide B</div></x-ui.carousel>')
        ->assertSeeHtml('aria-label="Slide anterior"')
        ->assertSeeHtml('aria-label="Próximo slide"')
        ->assertSeeHtml(':aria-label="`Ir para o slide ${i}`"');
});

test('the carousel hides its controls when asked to', function () {
    $this->blade('<x-ui.carousel :show-controls="false"><div>Slide A</div><div>Slide B</div></x-ui.carousel>')
        ->assertDontSeeHtml('aria-label="Slide anterior"')
        ->assertDontSeeHtml('aria-label="Próximo slide"')
        ->assertDontSeeHtml('Ir para o slide');
});

test('the carousel advances on a timer with the given interval when autoplay is on', function () {
    $this->blade('<x-ui.carousel :autoplay="true" :interval="7000"><div>Slide A</div><div>Slide B</div></x-ui.carousel>')
        ->assertSeeHtml('setInterval(() => this.next(), 7000)');
});

test('the carousel does not schedule a timer when autoplay is off', function () {
    $this->blade('<x-ui.carousel><div>Slide A</div><div>Slide B</div></x-ui.carousel>')
        ->assertDontSeeHtml('setInterval');
});
