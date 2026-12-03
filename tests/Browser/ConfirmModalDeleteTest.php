<?php

use App\Models\ForumTopic;
use App\Models\User;
use Pest\Browser\Execution;

/**
 * Regressão real do bug: os botões de excluir do SITE chamam confirmAction(),
 * que só existia no bundle do admin (o layout do site não carrega o app.js) —
 * no site o clique dava ReferenceError e nada acontecia. Só um clique de
 * verdade no navegador prova que o modal abre e que a exclusão só ocorre
 * depois de confirmar.
 */
test('deleting a forum topic on the site asks for confirmation and deletes only after confirming', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->for($user, 'author')->create(['title' => 'Tópico para excluir']);
    $this->actingAs($user);

    // Caminho relativo (não route()): ver o comentário em ArticleEditorFeaturesTest.
    $page = visit('/forum/'.$topic->id);

    // Cancelar fecha o modal e não exclui nada.
    $page->click('text=Excluir tópico');
    $page->assertSee('Confirma a exclusão deste tópico e de todas as respostas?');
    $page->click('[role="alertdialog"] >> text=Cancelar');
    $page->assertMissing('[role="alertdialog"]');
    expect(ForumTopic::find($topic->id))->not->toBeNull();

    // Confirmar exclui.
    $page->click('text=Excluir tópico');
    $page->click('[role="alertdialog"] >> text=Confirmar');
    // O banco só muda depois do round-trip do Livewire: repete a checagem até o timeout.
    Execution::instance()->waitForExpectation(
        fn () => expect(ForumTopic::find($topic->id))->toBeNull(),
    );
    $page->assertNoJavascriptErrors();
});
