<?php

use App\Models\Event;
use App\Models\EventCategory;
use Pest\Browser\Execution;

/**
 * Regressão real do arrastar-e-soltar do calendário mensal do admin: o chip
 * de um evento é arrastado de um dia para outro (HTML5 drag-and-drop — o
 * dragstart grava o JSON em dataTransfer e o drop da célula do dia o lê e
 * chama rescheduleEvent). Livewire::test() chama rescheduleEvent() direto e
 * nunca executa esses handlers do Alpine: só um arrastar de verdade no
 * navegador prova que o gesto reagenda o evento no banco.
 */
test('dragging an event to another day of the admin month calendar moves it to that day, keeping its time and duration', function () {
    actingAsRole('Administrador');

    // Os dias 10 e 20 existem em qualquer mês e aparecem na grade que abre em
    // "hoje" (o mês corrente). Cada célula tem wire:key="month-day-AAAA-MM-DD".
    $from = now()->startOfMonth()->addDays(9);
    $to = now()->startOfMonth()->addDays(19);

    $event = Event::factory()->create([
        'title' => 'Reunião de Planejamento',
        'event_category_id' => EventCategory::factory()->create()->id,
        'starts_at' => $from->copy()->setTime(14, 30),
        'ends_at' => $from->copy()->setTime(16, 0),
        'is_published' => true,
    ]);

    // Caminho relativo (não route()): ver o comentário em ArticleEditorFeaturesTest.
    $page = visit('/admin/eventos');

    // O chip é o único <button> da célula de origem; o alvo é a célula inteira.
    // O reagendamento só chega ao banco depois do round-trip do Livewire (drop ->
    // servidor -> grava): a checagem abaixo é repetida até o timeout, sem sleep fixo.
    $page->drag(
        '[wire\\:key="month-day-'.$from->format('Y-m-d').'"] button',
        '[wire\\:key="month-day-'.$to->format('Y-m-d').'"]',
    );

    Execution::instance()->waitForExpectation(function () use ($event, $to) {
        $event->refresh();

        expect($event->starts_at->format('Y-m-d H:i'))->toBe($to->format('Y-m-d').' 14:30')
            ->and($event->ends_at->format('Y-m-d H:i'))->toBe($to->format('Y-m-d').' 16:00');
    });
    $page->assertNoJavaScriptErrors();
});
