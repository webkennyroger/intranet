<?php

use App\Livewire\Admin\Events\EventIndex;
use App\Livewire\Site\Events\EventsIndex;
use App\Livewire\Site\Search\SearchIndex;
use Livewire\Livewire;

/*
 * Estado forjado: parâmetros de URL em formato de lista (?q[]=x) e propriedades
 * públicas fora do intervalo não podem derrubar a página com erro 500.
 */

test('a busca do site ignora ?q[]= (lista) em vez de dar erro 500', function () {
    actingAsRole('Defensor');

    Livewire::withQueryParams(['q' => ['x']])
        ->test(SearchIndex::class)
        ->assertSet('q', '')
        ->assertOk();

    $this->get('/busca?q[]=x')->assertOk();
});

test('o calendário admin ignora ?cursor[]= e ?calendarView[]= (listas)', function () {
    actingAsRole('Administrador');
    $this->travelTo('2026-03-15 10:00:00');

    Livewire::withQueryParams(['cursor' => ['x'], 'calendarView' => ['x']])
        ->test(EventIndex::class)
        ->assertSet('cursor', '2026-03-15')
        ->assertSet('calendarView', 'month')
        ->assertOk();

    $this->get(route('admin.events.index', ['cursor' => ['x'], 'calendarView' => ['x']]))->assertOk();
});

test('a agenda do site volta a um mês válido quando month e year chegam forjados', function (int $month, int $year) {
    actingAsRole('Defensor');

    Livewire::test(EventsIndex::class)
        ->set('month', $month)
        ->set('year', $year)
        ->assertOk()
        ->call('nextMonth')
        ->assertOk()
        ->call('previousMonth')
        ->assertOk();
})->with([
    'mês 13' => [13, 2026],
    'mês 0' => [0, 2026],
    'mês negativo' => [-5, 2026],
    'ano gigante' => [6, 99999999],
    'ano zero' => [6, 0],
    'ambos absurdos' => [99, -99999],
]);

test('a agenda do site mostra o mês limitado ao intervalo quando month é forjado', function () {
    actingAsRole('Defensor');

    Livewire::test(EventsIndex::class)
        ->set('year', 2026)
        ->set('month', 13)
        ->assertSee('dezembro de 2026');
});
