<?php

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Support\Carbon;

// O Laravel não ajusta o Carbon sozinho, mas o provider que o próprio Carbon
// registra (Carbon\Laravel\ServiceProvider) aplica "app.locale" no boot. Estes
// testes garantem o resultado: datas sem "->locale('pt_BR')" saem em português.

test('renders month and weekday names in Portuguese without an explicit locale', function () {
    $date = Carbon::parse('2026-03-15 10:30:00');

    expect($date->isoFormat('dddd, D [de] MMMM [de] YYYY'))->toBe('domingo, 15 de março de 2026')
        ->and($date->translatedFormat('F'))->toBe('março')
        ->and($date->translatedFormat('l'))->toBe('domingo');
});

test('renders relative dates in Portuguese', function () {
    $this->travelTo('2026-03-15 10:00:00');

    expect(now()->subDay()->diffForHumans())->toBe('há 1 dia')
        ->and(now()->subMinutes(5)->diffForHumans())->toBe('há 5 minutos')
        ->and(now()->addHours(3)->diffForHumans())->toBe('em 3 horas');
});

test('renders immutable dates and intervals in Portuguese too', function () {
    expect(CarbonImmutable::parse('2026-12-25')->isoFormat('MMMM'))->toBe('dezembro')
        ->and(CarbonInterval::days(3)->forHumans())->toBe('3 dias');
});

test('uses the Portuguese translations for validation messages', function () {
    expect(__('validation.required', ['attribute' => 'título']))->toBe('O campo título é obrigatório.');
});
