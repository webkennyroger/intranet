<?php

use App\Models\SiteSetting;

/**
 * Salvar a cor de destaque recarrega a página de verdade (o <style> do <head> só
 * é montado no carregamento inicial) e o aviso "salva com sucesso" viaja no
 * evento: é guardado no sessionStorage, o reload acontece e a página recarregada
 * o mostra uma única vez. Um flash de sessão não serve (o Livewire o apaga em
 * toda atualização que não redireciona), então só um navegador prova o fluxo.
 */
test('saving the accent color reloads the page with the new color and shows the success notice once', function () {
    actingAsRole('Super Administrador');

    // Caminho relativo (não route()): ver o comentário em ArticleEditorFeaturesTest.
    $page = visit('/admin/aparencia');

    $page->click('[aria-label="Blue (#2B7FFF)"]');
    // As asserções do Pest Browser (assertSee, assertScript...) refazem a checagem
    // até o timeout: esperam o round-trip do Livewire e o reload, sem sleep fixo.
    $page->click('text=Salvar cor');

    $page->assertSee('Cor de destaque salva com sucesso.');
    expect(SiteSetting::current()->primary_color)->toBe('#2B7FFF');

    // O reload já aplicou a cor nova no <head>.
    $page->assertSourceHas('--admin-primary: #2B7FFF');

    // O aviso é de uma vez só: um segundo reload não o mostra de novo.
    // O marcador só some quando o reload termina e o Alpine da página nova já
    // montou o componente (é aí que o aviso, se existisse, seria disparado).
    $page->script('window.__antesDoReload = true; window.location.reload()');
    $page->assertScript('window.__antesDoReload === undefined && document.querySelector(\'[x-init="showSavedNotice()"]\')?._x_dataStack !== undefined');
    $page->assertDontSee('Cor de destaque salva com sucesso.');

    $page->assertNoJavascriptErrors();
});
