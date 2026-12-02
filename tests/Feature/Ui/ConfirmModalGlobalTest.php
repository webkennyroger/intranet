<?php

use App\Models\ForumTopic;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

// Os testes Feature rodam com withoutVite(): achar "window.confirmAction" no
// HTML prova que a definição vem do próprio confirm-modal e não do bundle do
// app.js — que só o layout do admin carrega (o do site não).

test('a site page with delete buttons defines window.confirmAction', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->for($user, 'author')->create();

    $this->actingAs($user)->get(route('forum.show', $topic))
        ->assertOk()
        ->assertSee('Excluir tópico')
        ->assertSee('window.confirmAction', false);
});

test('an admin page defines window.confirmAction', function () {
    actingAsRole('Administrador');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('window.confirmAction', false);
});

test('the confirm modal is named and described by its message element', function () {
    $html = Blade::render('<x-ui.confirm-modal />');

    preg_match('/aria-labelledby="([^"]+)"/', $html, $labelledBy);
    preg_match('/aria-describedby="([^"]+)"/', $html, $describedBy);

    expect($labelledBy)->toHaveKey(1)
        ->and($describedBy)->toHaveKey(1)
        ->and($describedBy[1])->toBe($labelledBy[1])
        ->and($html)->toContain('id="'.$labelledBy[1].'"');
});

test('the confirm modal traps focus so it can stack on top of another open modal', function () {
    expect(Blade::render('<x-ui.confirm-modal />'))->toContain('x-trap="open"');
});
