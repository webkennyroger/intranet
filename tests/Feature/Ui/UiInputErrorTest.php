<?php

use App\Livewire\Admin\Services\ServiceLinkForm;
use Livewire\Livewire;

// input, textarea e select compartilham a mesma regra: sem a prop "error", o
// erro vem do $errors, pelo nome do campo (wire:model ou "name").

test('a field shows the validation error of its wire:model name without an explicit error prop', function (string $field) {
    $this->withViewErrors(['title' => ['O título informado é inválido.']]);

    $this->blade('<x-ui.'.$field.' wire:model="title" label="Título" />')
        ->assertSee('O título informado é inválido.')
        ->assertSeeHtml('aria-invalid="true"');
})->with(['input', 'textarea', 'select']);

test('a field resolves the error name from wire:model modifiers and dotted names', function (string $field, string $attribute, string $errorKey) {
    $this->withViewErrors([$errorKey => ['Valor inválido.']]);

    $this->blade('<x-ui.'.$field.' '.$attribute.' />')
        ->assertSee('Valor inválido.');
})->with(['input', 'textarea', 'select'])->with([
    'live with debounce' => ['wire:model.live.debounce.400ms="title"', 'title'],
    'blur on a form object' => ['wire:model.blur="form.title"', 'form.title'],
    'array item' => ['wire:model="links.0.url"', 'links.0.url'],
]);

test('a field without wire:model falls back to its name attribute', function (string $field) {
    $this->withViewErrors(['email' => ['E-mail inválido.']]);

    $this->blade('<x-ui.'.$field.' name="email" />')
        ->assertSee('E-mail inválido.')
        ->assertSeeHtml('aria-invalid="true"');
})->with(['input', 'textarea', 'select']);

test('an explicit error prop wins over the validation error bag', function (string $field) {
    $this->withViewErrors(['title' => ['Mensagem do $errors.']]);

    $this->blade('<x-ui.'.$field.' wire:model="title" error="Mensagem explícita." />')
        ->assertSee('Mensagem explícita.')
        ->assertDontSee('Mensagem do $errors.');
})->with(['input', 'textarea', 'select']);

test('an explicit empty error prop keeps the field free of errors', function (string $field) {
    $this->withViewErrors(['title' => ['Mensagem do $errors.']]);

    $this->blade('<x-ui.'.$field.' wire:model="title" :error="\'\'" />')
        ->assertDontSee('Mensagem do $errors.')
        ->assertDontSeeHtml('aria-invalid');
})->with(['input', 'textarea', 'select']);

test('a field without an error shows its hint and no error attributes', function (string $field) {
    $this->withViewErrors(['outro-campo' => ['Erro de outro campo.']]);

    $this->blade('<x-ui.'.$field.' wire:model="title" hint="Dica do campo." />')
        ->assertSee('Dica do campo.')
        ->assertDontSee('Erro de outro campo.')
        ->assertDontSeeHtml('aria-invalid')
        ->assertDontSeeHtml('aria-describedby');
})->with(['input', 'textarea', 'select']);

test('a field is linked to its error message through aria-describedby', function (string $field) {
    $this->withViewErrors(['email' => ['E-mail inválido.']]);

    $this->blade('<x-ui.'.$field.' wire:model="email" id="email" />')
        ->assertSeeHtml('aria-describedby="email-error"')
        ->assertSeeHtml('<p id="email-error"');
})->with(['input', 'textarea', 'select']);

test('a field without an id derives the error message id from its dotted name', function (string $field) {
    $this->withViewErrors(['links.0.url' => ['URL inválida.']]);

    $this->blade('<x-ui.'.$field.' wire:model="links.0.url" />')
        ->assertSeeHtml('aria-describedby="field-links-0-url-error"')
        ->assertSeeHtml('<p id="field-links-0-url-error"');
})->with(['input', 'textarea', 'select']);

test('a field renders without a shared error bag', function (string $field) {
    $this->blade('<x-ui.'.$field.' wire:model="title" label="Título" />')
        ->assertSee('Título')
        ->assertDontSeeHtml('aria-invalid');
})->with(['input', 'textarea', 'select']);

test('a real Livewire form shows the validation error under the field', function () {
    actingAsRole('Administrador');

    Livewire::test(ServiceLinkForm::class)
        ->call('save')
        ->assertSee('O campo título é obrigatório.')
        ->assertSeeHtml('aria-describedby="field-title-error"');
});
