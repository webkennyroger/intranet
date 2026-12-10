<?php

use App\Models\BirthdayBanner;
use App\Models\User;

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
