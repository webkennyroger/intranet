<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Apaga do Histórico de Atividades os registros mais antigos que N meses
 * (padrão 12), para a tabela não crescer sem limite. Agendado todo dia em
 * routes/console.php; precisa do agendador rodando (php artisan schedule:work
 * ou o cron do `schedule:run`).
 */
#[Signature('activity-log:prune {--months=12 : Guarda os registros dos últimos N meses}')]
#[Description('Apaga do histórico de atividades os registros mais antigos que o período informado (padrão: 12 meses)')]
class PruneActivityLog extends Command
{
    /**
     * Quantos registros cada DELETE apaga: o SQLite tem um único escritor, e
     * apagar anos de histórico de uma vez travaria as gravações do sistema.
     */
    private const BATCH = 1000;

    public function handle(): int
    {
        $months = filter_var($this->option('months'), FILTER_VALIDATE_INT);

        if ($months === false || $months < 1) {
            $this->components->error('A opção --months precisa ser um número inteiro maior ou igual a 1.');

            return self::INVALID;
        }

        $cutoff = now()->subMonths($months);
        $deleted = 0;

        do {
            $ids = ActivityLog::query()->where('created_at', '<', $cutoff)->limit(self::BATCH)->pluck('id');
            $deleted += ActivityLog::query()->whereKey($ids)->delete();
        } while ($ids->count() === self::BATCH);

        $this->components->info("{$deleted} registro(s) com mais de {$months} mês(es) apagado(s) do histórico de atividades.");

        return self::SUCCESS;
    }
}
