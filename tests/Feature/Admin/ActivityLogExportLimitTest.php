<?php

use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Services\ActivityLogExportService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * A exportação não lê o histórico inteiro para a memória: lê aos poucos e só
 * até um teto de linhas por formato; passando dele, o arquivo traz os registros
 * mais recentes e um aviso em português diz que foi limitado.
 */

/**
 * Cria $count registros, do mais antigo ("Registro 1") ao mais novo.
 */
function activityLogsForExport(int $count): void
{
    foreach (range(1, $count) as $number) {
        $log = ActivityLog::create(['action' => 'created', 'description' => "Registro {$number}"]);
        $log->forceFill(['created_at' => now()->subMinutes($count - $number)])->saveQuietly();
    }
}

function sheetDescriptions(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'activity-log-');
    file_put_contents($path, $bytes);

    try {
        return array_column(IOFactory::load($path)->getActiveSheet()->toArray(), 1);
    } finally {
        unlink($path);
    }
}

test('the Excel export stops at the limit, keeps the newest records and warns that it was limited', function () {
    actingAsRole('Super Administrador');
    activityLogsForExport(5);
    app()->bind(ActivityLogExportService::class, fn () => new ActivityLogExportService(pdfLimit: 2, xlsxLimit: 3));

    $component = Livewire::test(ActivityLogIndex::class)->call('exportExcel');

    $component->assertFileDownloaded()
        ->assertDispatched('toast', variant: 'warning');
    expect(sheetDescriptions(base64_decode($component->effects['download']['content'])))
        ->toBe(['Descrição', 'Registro 5', 'Registro 4', 'Registro 3']);
});

test('the PDF export stops at its own, smaller limit and warns about it', function () {
    actingAsRole('Super Administrador');
    activityLogsForExport(5);
    app()->bind(ActivityLogExportService::class, fn () => new ActivityLogExportService(pdfLimit: 2, xlsxLimit: 3));

    $component = Livewire::test(ActivityLogIndex::class)->call('exportPdf');

    $component->assertFileDownloaded(contentType: 'application/pdf')
        ->assertDispatched('toast', fn (string $name, array $params) => $params['variant'] === 'warning'
            && str_contains($params['message'], 'limitada aos 2 registros mais recentes'));
    expect(base64_decode($component->effects['download']['content']))->toStartWith('%PDF');
});

test('an export within the limit downloads everything without a warning', function () {
    actingAsRole('Super Administrador');
    activityLogsForExport(3);
    app()->bind(ActivityLogExportService::class, fn () => new ActivityLogExportService(pdfLimit: 3, xlsxLimit: 3));

    $component = Livewire::test(ActivityLogIndex::class)->call('exportExcel');

    $component->assertFileDownloaded()->assertNotDispatched('toast');
    expect(sheetDescriptions(base64_decode($component->effects['download']['content'])))
        ->toBe(['Descrição', 'Registro 3', 'Registro 2', 'Registro 1']);
});

test('the export reads the history in chunks instead of loading every record at once', function () {
    actingAsRole('Super Administrador');
    activityLogsForExport(1200);
    app()->bind(ActivityLogExportService::class, fn () => new ActivityLogExportService(pdfLimit: 5000, xlsxLimit: 5000));
    $component = Livewire::test(ActivityLogIndex::class);

    DB::enableQueryLog();
    $component->call('exportExcel');
    $logSelects = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql) => str_starts_with($sql, 'select * from "activity_logs"'));

    // 1200 registros em blocos de 500: 3 consultas; as demais são a página de 10 da tela.
    expect($logSelects->filter(fn (string $sql) => str_contains($sql, 'limit 500')))->toHaveCount(3)
        ->and($logSelects->reject(fn (string $sql) => str_contains($sql, 'limit 500') || str_contains($sql, 'limit 10')))->toBeEmpty();
});
