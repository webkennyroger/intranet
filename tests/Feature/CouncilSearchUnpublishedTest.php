<?php

use App\Livewire\Admin\Council\CouncilProcessIndex;
use App\Livewire\Site\Council\CouncilIndex;
use App\Models\CouncilProcess;
use App\Models\User;
use Livewire\Livewire;

/*
 * Busca do Conselho Superior (página pública e tela admin). O site nunca pode
 * revelar um processo em rascunho — os OR dos campos de texto, sem
 * agrupamento, anulavam o filtro "publicado" — e o que se digita vale como
 * texto puro: os curingas % e _ do LIKE não podem casar com tudo.
 */

dataset('council search terms taken literally', [
    'percent sign' => ['%', 'Reajuste de 10% no subsídio', 'Reajuste do subsídio'],
    'underscore' => ['_', 'Processo_interno', 'Processo interno'],
    'exclamation mark' => ['!', 'Atenção! Prazo vencido', 'Atenção prazo vencido'],
]);

test('the public search never reveals an unpublished process that matches the term', function (string $column) {
    test()->actingAs(User::factory()->create());
    CouncilProcess::factory()->unpublished()->create([$column => 'Marcador reservado rascunho']);
    CouncilProcess::factory()->create([$column => 'Marcador reservado publicado']);

    Livewire::test(CouncilIndex::class)
        ->set('search', 'Marcador reservado')
        ->assertSee('Marcador reservado publicado')
        ->assertDontSee('Marcador reservado rascunho');
})->with([
    'sei number' => 'sei_number',
    'subject' => 'subject',
    'assigned to' => 'assigned_to',
    'interested party' => 'interested_party',
]);

test('the public search takes the characters % _ and ! literally instead of as wildcards', function (string $term, string $matching, string $other) {
    test()->actingAs(User::factory()->create());
    CouncilProcess::factory()->create(['subject' => $matching]);
    CouncilProcess::factory()->create(['subject' => $other]);

    Livewire::test(CouncilIndex::class)
        ->set('search', $term)
        ->assertSee($matching)
        ->assertDontSee($other);
})->with('council search terms taken literally');

test('the admin search takes the characters % _ and ! literally instead of as wildcards', function (string $term, string $matching, string $other) {
    actingAsRole('Defensor');
    CouncilProcess::factory()->create(['subject' => $matching]);
    CouncilProcess::factory()->create(['subject' => $other]);

    Livewire::test(CouncilProcessIndex::class)
        ->set('processSearch', $term)
        ->assertSee($matching)
        ->assertDontSee($other);
})->with('council search terms taken literally');

test('the admin search still finds draft processes', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->unpublished()->create(['subject' => 'Assunto do rascunho']);
    CouncilProcess::factory()->create(['subject' => 'Outro tema']);

    Livewire::test(CouncilProcessIndex::class)
        ->set('processSearch', 'Assunto do rascunho')
        ->assertSee('Assunto do rascunho')
        ->assertDontSee('Outro tema');
});
