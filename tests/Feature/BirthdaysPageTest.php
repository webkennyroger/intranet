<?php

use App\Livewire\Site\Birthdays\BirthdaysIndex;
use App\Models\BirthdayBanner;
use App\Models\User;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

test('the birthdays page shows an empty state when no banner is published for the current month', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('birthdays.index'))
        ->assertOk()
        ->assertSee('Nenhum banner cadastrado para este mês.');
});

test('the birthdays page shows the current month\'s published banner image', function () {
    $user = User::factory()->create();
    $banner = BirthdayBanner::factory()->create(['month' => now()->month, 'is_published' => true]);
    $otherMonthBanner = BirthdayBanner::factory()->create(['month' => now()->subMonths(2)->month === now()->month ? now()->addMonths(2)->month : now()->subMonths(2)->month]);

    $this->actingAs($user)->get(route('birthdays.index'))
        ->assertOk()
        ->assertSee($banner->imageUrl(), false)
        ->assertDontSee($otherMonthBanner->imageUrl(), false);
});

test('the birthdays page shows the banner of the month chosen in the URL', function () {
    $user = User::factory()->create();
    $currentBanner = BirthdayBanner::factory()->create(['month' => 6, 'is_published' => true]);
    $chosenBanner = BirthdayBanner::factory()->create(['month' => 10, 'is_published' => true]);

    $this->actingAs($user)->get(route('birthdays.index', ['mes' => 10]))
        ->assertOk()
        ->assertSee($chosenBanner->imageUrl(), false)
        ->assertDontSee($currentBanner->imageUrl(), false);
});

test('the birthdays page shows the empty state for a chosen month without a published banner', function () {
    $user = User::factory()->create();
    BirthdayBanner::factory()->create(['month' => 6, 'is_published' => true]);
    BirthdayBanner::factory()->create(['month' => 10, 'is_published' => false]);

    $this->actingAs($user)->get(route('birthdays.index', ['mes' => 10]))
        ->assertOk()
        ->assertSee('Nenhum banner cadastrado para este mês.');
});

test('the birthdays page does not show an unpublished banner for the current month', function () {
    $user = User::factory()->create();
    $banner = BirthdayBanner::factory()->create(['month' => now()->month, 'is_published' => false]);

    $this->actingAs($user)->get(route('birthdays.index'))
        ->assertOk()
        ->assertDontSee($banner->imageUrl(), false);
});

test('the birthdays page shows only the banner, with no list of people', function () {
    User::factory()->create(['name' => 'Aniversariante de Junho', 'birth_date' => '1990-06-15']);

    $this->actingAs(User::factory()->create())->get(route('birthdays.index'))
        ->assertOk()
        ->assertDontSee('Aniversariante de Junho')
        ->assertDontSee('Nenhum aniversariante neste mês.');
});

test('the page names the chosen month in Portuguese even when the app locale is not Portuguese', function () {
    app()->setLocale('en');

    $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => 3]))
        ->assertSee('Aniversariantes de março')
        ->assertDontSee('March');
});

test('the selector offers the twelve months, marking the chosen one', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => 10]))->getContent();

    expect(substr_count($html, 'wire:click="selectMonth('))->toBe(12)
        ->and(substr_count($html, 'aria-pressed="true"'))->toBe(1)
        ->and($html)->toMatch('/aria-label="Outubro"[^>]*aria-pressed="true"/s');
});

test('falls back to the current month when the month in the URL is not a number from 1 to 12', function (string $month) {
    $html = $this->actingAs(User::factory()->create())->get(route('birthdays.index', ['mes' => $month]))->getContent();

    expect($html)->toContain('Aniversariantes de junho')
        ->and($html)->toMatch('/aria-label="Junho"[^>]*aria-pressed="true"/s');
})->with(['zero' => '0', 'thirteen' => '13', 'negative' => '-1', 'text' => 'abc', 'decimal' => '3.5']);

test('choosing a month in the selector changes the banner, and a month out of range is ignored', function () {
    $currentBanner = BirthdayBanner::factory()->create(['month' => 6, 'is_published' => true]);
    $chosenBanner = BirthdayBanner::factory()->create(['month' => 10, 'is_published' => true]);

    Livewire::actingAs(User::factory()->create())
        ->test(BirthdaysIndex::class)
        ->assertSee($currentBanner->imageUrl(), false)
        ->call('selectMonth', 10)
        ->assertSet('month', '10')
        ->assertSee($chosenBanner->imageUrl(), false)
        ->assertDontSee($currentBanner->imageUrl(), false)
        ->call('selectMonth', 13)
        ->assertSet('month', '10')
        ->call('selectMonth', 0)
        ->assertSet('month', '10');
});

test('a guest is redirected to login from the birthdays page', function () {
    $this->get(route('birthdays.index'))->assertRedirect(route('login'));
});
