<?php

use App\Enums\UserStatus;
use App\Livewire\Site\Birthdays\BirthdaysIndex;
use App\Models\User;
use Livewire\Livewire;

/*
 * Lista da página de Aniversariantes (abaixo do banner): usuários ATIVOS e
 * não excluídos cujo mês de `users.birth_date` é o mês atual, em ordem de
 * dia, mostrando só o dia e o mês (nunca o ano nem a idade) e destacando
 * quem faz aniversário hoje.
 */

/**
 * Conteúdo de cada linha da lista marcada como "hoje" (aria-current="date").
 *
 * @return list<string>
 */
function birthdayRowsMarkedAsToday(string $html): array
{
    preg_match_all('/<li[^>]*aria-current="date"[^>]*>(.*?)<\/li>/s', $html, $rows);

    return $rows[1];
}

dataset('users left out of the birthday list', [
    'birthday in the next month' => [['birth_date' => '1990-04-01']],
    'birthday in the previous month' => [['birth_date' => '1990-02-28']],
    'blocked user' => [['birth_date' => '1990-03-11', 'status' => UserStatus::Blocked]],
    'deleted user' => [['birth_date' => '1990-03-12', 'deleted_at' => '2026-03-01 08:00:00']],
    'user without a birth date' => [['birth_date' => null]],
]);

test('lists the users with a birthday in the current month, ordered by day', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Carla Vinte', 'birth_date' => '2000-03-20']);
    User::factory()->create(['name' => 'Ana Dois', 'birth_date' => '1990-03-02']);
    User::factory()->create(['name' => 'Bruno Quinze', 'birth_date' => '1985-03-15']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertOk()
        ->assertSeeInOrder(['Ana Dois', '2 de março', 'Bruno Quinze', '15 de março', 'Carla Vinte', '20 de março']);
});

test('keeps people with a birthday on the same day in alphabetical order', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Zilda Mesma Data', 'birth_date' => '1990-03-10']);
    User::factory()->create(['name' => 'Alice Mesma Data', 'birth_date' => '1995-03-10']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertSeeInOrder(['Alice Mesma Data', 'Zilda Mesma Data']);
});

test('leaves out of the list users who are not eligible', function (array $attributes) {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Fulana Fora da Lista', ...$attributes]);
    User::factory()->create(['name' => 'Beltrana da Lista', 'birth_date' => '1990-03-20']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertSee('Beltrana da Lista')
        ->assertDontSee('Fulana Fora da Lista');
})->with('users left out of the birthday list');

test('shows only the day and the month of each birthday, never the year or the age', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Ana Reservada', 'birth_date' => '1987-03-02']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertSee('Ana Reservada')
        ->assertSee('2 de março')
        ->assertDontSee('1987')
        ->assertDontSee('39 anos');
});

test('highlights only the users who have a birthday today', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Hoje', 'birth_date' => '1985-03-15']);
    User::factory()->create(['name' => 'Aniversariante de Ontem', 'birth_date' => '1985-03-14']);
    User::factory()->create(['name' => 'Aniversariante de Amanha', 'birth_date' => '1985-03-16']);

    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index'))->getContent();

    $rows = birthdayRowsMarkedAsToday($html);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toContain('Aniversariante de Hoje')->toContain('Hoje');
});

test('does not highlight anyone when nobody has a birthday today', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Ontem', 'birth_date' => '1985-03-14']);

    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index'))->getContent();

    expect(birthdayRowsMarkedAsToday($html))->toBe([]);
});

test('lists a leap-day birthday in February of a common year without breaking', function () {
    $this->travelTo('2027-02-10 10:00:00');
    User::factory()->create(['name' => 'Bissexta Silva', 'birth_date' => '1996-02-29']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertOk()
        ->assertSee('Bissexta Silva')
        ->assertSee('29 de fevereiro');
});

test('highlights a leap-day birthday on February 29 of a leap year', function () {
    $this->travelTo('2028-02-29 10:00:00');
    User::factory()->create(['name' => 'Bissexta Silva', 'birth_date' => '1996-02-29']);

    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index'))->getContent();

    $rows = birthdayRowsMarkedAsToday($html);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toContain('Bissexta Silva');
});

test('shows a friendly message when nobody has a birthday this month', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Abril', 'birth_date' => '1990-04-01']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertOk()
        ->assertSee('Nenhum aniversariante neste mês.')
        ->assertDontSee('Aniversariante de Abril');
});

test('writes the month and the days in Portuguese even when the app locale is not Portuguese', function () {
    app()->setLocale('en');
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Ana Pontual', 'birth_date' => '1990-03-02']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index'));

    $response->assertSee('Aniversariantes de março')
        ->assertSee('2 de março')
        ->assertDontSee('March');
});

test('lists the birthdays of the month chosen in the URL instead of the current month', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Marco', 'birth_date' => '1990-03-02']);
    User::factory()->create(['name' => 'Aniversariante de Outubro', 'birth_date' => '1990-10-09']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => 10]));

    $response->assertOk()
        ->assertSee('Aniversariantes de outubro')
        ->assertSee('Aniversariante de Outubro')
        ->assertSee('9 de outubro')
        ->assertDontSee('Aniversariante de Marco');
});

test('only highlights today in the current month, not in another month with the same day', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Outubro', 'birth_date' => '1990-10-15']);

    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => 10]))->getContent();

    expect($html)->toContain('Aniversariante de Outubro')
        ->and(birthdayRowsMarkedAsToday($html))->toBe([]);
});

test('falls back to the current month when the month in the URL is not a number from 1 to 12', function (string $month) {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Marco', 'birth_date' => '1990-03-02']);

    $response = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => $month]));

    $response->assertOk()
        ->assertSee('Aniversariantes de março')
        ->assertSee('Aniversariante de Marco');
})->with(['zero' => '0', 'thirteen' => '13', 'negative' => '-1', 'text' => 'abc', 'decimal' => '3.5']);

test('choosing a month in the selector changes the list, and a month out of range is ignored', function () {
    $this->travelTo('2026-03-15 10:00:00');
    User::factory()->create(['name' => 'Aniversariante de Marco', 'birth_date' => '1990-03-02']);
    User::factory()->create(['name' => 'Aniversariante de Outubro', 'birth_date' => '1990-10-09']);

    Livewire::actingAs(User::factory()->create())
        ->test(BirthdaysIndex::class)
        ->assertSee('Aniversariante de Marco')
        ->call('selectMonth', 10)
        ->assertSet('month', '10')
        ->assertSee('Aniversariante de Outubro')
        ->assertDontSee('Aniversariante de Marco')
        ->call('selectMonth', 13)
        ->assertSet('month', '10')
        ->call('selectMonth', 0)
        ->assertSet('month', '10');
});

test('the selector offers the twelve months, marking the chosen one', function () {
    $this->travelTo('2026-03-15 10:00:00');

    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => 10]))->getContent();

    expect(substr_count($html, 'wire:click="selectMonth('))->toBe(12)
        ->and(substr_count($html, 'aria-pressed="true"'))->toBe(1)
        ->and($html)->toMatch('/aria-label="Outubro"[^>]*aria-pressed="true"/s');
});

test('a guest is redirected to login from the birthdays page', function () {
    $this->get(route('birthdays.index'))->assertRedirect(route('login'));
});
