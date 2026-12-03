<?php

use App\Models\Article;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * Regressão real do bug: o carrossel "Últimas Notícias" da Início esconde os
 * slides com a classe "hidden" aplicada direto no DOM. Ao curtir uma matéria o
 * Livewire re-renderiza a página e o morph restaurava o atributo class dos
 * slides, então TODOS apareciam de uma vez. Um teste via Livewire::test() não
 * reproduz isso (não executa o Alpine nem o morph do DOM): só um clique de
 * verdade no navegador prova que continua visível um slide só.
 */
test('the Últimas Notícias carousel keeps showing a single slide after liking an article', function () {
    actingAsRole('Administrador');

    // 9 matérias publicadas: a mais recente vira a manchete e as 8 restantes
    // formam 2 slides de 4 em "Últimas Notícias" (Matéria 2 a 5 no primeiro).
    Article::factory()
        ->count(9)
        ->sequence(fn (Sequence $sequence) => [
            'title' => 'Matéria '.($sequence->index + 1),
            'published_at' => now()->subHours($sequence->index),
        ])
        ->create(['is_published' => true]);

    // A Início tem outros carrosséis (eventos, galeria): tudo é procurado só na
    // seção "Últimas Notícias". Os slides são os filhos diretos do trilho
    // (x-ref="track"); a classe "hidden" os tira do fluxo (display: none).
    $slides = <<<'JS'
        (() => {
            const section = Array.from(document.querySelectorAll('section'))
                .find((candidate) => candidate.querySelector('h3')?.textContent.includes('Últimas Notícias'));
            const slides = Array.from(section.querySelectorAll('[x-ref=track] > *'));
            const visible = slides.filter((slide) => getComputedStyle(slide).display !== 'none');

            return slides.length + ' slides, ' + visible.length + ' visível';
        })()
        JS;

    // O coração do card vira "sólido" quando a curtida é aplicada: prova que a
    // resposta do Livewire já foi recebida e o morph rodou.
    $heartIsSolid = <<<'JS'
        (() => {
            const section = Array.from(document.querySelectorAll('section'))
                .find((candidate) => candidate.querySelector('h3')?.textContent.includes('Últimas Notícias'));

            return Array.from(section.querySelectorAll('article'))
                .find((card) => card.textContent.includes('Matéria 3'))
                .querySelector('button[aria-label="Curtir matéria"] i')
                .classList.contains('fa-solid');
        })()
        JS;

    $page = visit('/inicio');

    $page->assertScript($slides, '2 slides, 1 visível');

    // As asserções do Pest Browser (assertScript) refazem a checagem até o
    // timeout: esperam o round-trip do Livewire (clique -> servidor -> DOM).
    $page->click('section:has-text("Últimas Notícias") article:has-text("Matéria 3") button[aria-label="Curtir matéria"]');

    $page->assertScript($heartIsSolid)
        ->assertScript($slides, '2 slides, 1 visível')
        ->assertNoJavaScriptErrors();
});
