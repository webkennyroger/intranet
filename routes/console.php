<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// O histórico de atividades guarda 12 meses: todo dia, de madrugada, apaga o que
// passou disso. Só roda com o agendador ativo (`php artisan schedule:work`).
Schedule::command('activity-log:prune')->dailyAt('03:00')->withoutOverlapping();
