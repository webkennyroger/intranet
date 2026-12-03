<?php

use App\Models\ActivityLog;
use Illuminate\Console\Scheduling\Schedule;

/**
 * O histórico de atividades nunca era podado: o comando `activity-log:prune`
 * apaga o que passou de N meses (padrão 12) e o agendador o roda todo dia.
 */

/**
 * Cria um registro com a data de criação informada.
 */
function activityLogCreatedAt(string $description, string $createdAt): ActivityLog
{
    $log = ActivityLog::create(['action' => 'created', 'description' => $description]);
    $log->forceFill(['created_at' => $createdAt])->saveQuietly();

    return $log;
}

test('prunes the records older than 12 months by default and keeps the newer ones', function () {
    $this->travelTo('2026-12-03 10:00:00');
    activityLogCreatedAt('Velho', '2025-11-30 23:59:59');
    activityLogCreatedAt('Limite', '2025-12-03 10:00:01');
    activityLogCreatedAt('Recente', '2026-11-01 08:00:00');

    $this->artisan('activity-log:prune')
        ->expectsOutputToContain('1 registro(s) com mais de 12 mês(es) apagado(s)')
        ->assertSuccessful();

    expect(ActivityLog::orderBy('id')->pluck('description')->all())->toBe(['Limite', 'Recente']);
});

test('the --months option changes how much history is kept', function () {
    $this->travelTo('2026-12-03 10:00:00');
    activityLogCreatedAt('Há 7 meses', '2026-05-01 08:00:00');
    activityLogCreatedAt('Há 2 meses', '2026-10-01 08:00:00');

    $this->artisan('activity-log:prune', ['--months' => 6])->assertSuccessful();

    expect(ActivityLog::pluck('description')->all())->toBe(['Há 2 meses']);
});

test('prunes more records than fit in a single batch', function () {
    $this->travelTo('2026-12-03 10:00:00');
    $rows = collect(range(1, 2500))->map(fn (int $n) => [
        'action' => 'created', 'description' => "Antigo {$n}", 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
    ])->all();
    foreach (array_chunk($rows, 500) as $chunk) {
        ActivityLog::insert($chunk);
    }
    activityLogCreatedAt('Recente', '2026-12-01 08:00:00');

    $this->artisan('activity-log:prune')->expectsOutputToContain('2500 registro(s)')->assertSuccessful();

    expect(ActivityLog::pluck('description')->all())->toBe(['Recente']);
});

test('refuses a months value that is not a positive whole number and deletes nothing', function (string $months) {
    $this->travelTo('2026-12-03 10:00:00');
    activityLogCreatedAt('Velho', '2020-01-01 00:00:00');

    $this->artisan('activity-log:prune', ['--months' => $months])->assertFailed();

    expect(ActivityLog::count())->toBe(1);
})->with(['0', '-3', 'abc', '1.5']);

test('the scheduler runs the prune every day', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'activity-log:prune'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 3 * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
