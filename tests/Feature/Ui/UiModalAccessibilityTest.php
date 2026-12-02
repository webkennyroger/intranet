<?php

// O foco entrar no modal e voltar ao botão que o abriu é comportamento do
// plugin de foco do Alpine (x-trap), só verificável num navegador de verdade;
// aqui fica o que o servidor entrega: a marcação de diálogo e o gancho do foco.

test('the modal panel is a dialog named by its header and traps focus', function () {
    $this->blade('<x-ui.modal name="demo"><x-slot:header>Título do modal</x-slot:header> Corpo</x-ui.modal>')
        ->assertSeeHtml('role="dialog"')
        ->assertSeeHtml('aria-modal="true"')
        ->assertSeeHtml('aria-labelledby="modal-demo-title"')
        ->assertSeeHtml('<div id="modal-demo-title">Título do modal</div>')
        ->assertSeeHtml('x-trap="open"');
});

test('the modal does not claim a label when it has no header', function () {
    $this->blade('<x-ui.modal name="demo">Corpo</x-ui.modal>')
        ->assertSeeHtml('role="dialog"')
        ->assertDontSeeHtml('aria-labelledby');
});

test('the modal close button has an accessible name', function () {
    $this->blade('<x-ui.modal name="demo"><x-slot:header>Título</x-slot:header> Corpo</x-ui.modal>')
        ->assertSeeHtml('type="button" @click="open = false" aria-label="Fechar"');
});

test('each modal gets a title id derived from its own name', function () {
    $this->blade('<x-ui.modal name="event-12"><x-slot:header>Evento</x-slot:header> Corpo</x-ui.modal>')
        ->assertSeeHtml('aria-labelledby="modal-event-12-title"');
});
