<?php

use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogExportService;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * O Livewire só entrega um arquivo ao navegador quando a ação devolve uma
 * resposta de download (stream/arquivo): um `response()` comum é descartado e
 * o botão "Exportar" não faz nada. Estes testes usam `assertFileDownloaded`,
 * que falha se a ação não devolver uma resposta desse tipo, e abrem o arquivo
 * baixado para conferir o conteúdo.
 */

/**
 * Abre os bytes de um XLSX baixado e devolve a primeira planilha.
 */
function downloadedActivityLogSheet(string $bytes): Worksheet
{
    $path = tempnam(sys_get_temp_dir(), 'activity-log-');
    file_put_contents($path, $bytes);

    try {
        return IOFactory::load($path)->getActiveSheet();
    } finally {
        unlink($path);
    }
}

test('exporting to Excel makes the browser download a dated xlsx with Portuguese headers and dates', function () {
    $this->travelTo('2026-12-02 14:30:00');
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Mural "Boletim" criado(a)', 'user_id' => $admin->id, 'subject_type' => Article::class, 'subject_id' => 1]);
    $log->forceFill(['created_at' => '2026-12-01 09:05:07'])->saveQuietly();

    $component = Livewire::test(ActivityLogIndex::class)->call('exportExcel');

    $component->assertFileDownloaded('historico-de-atividades-2026-12-02.xlsx', contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect(downloadedActivityLogSheet(base64_decode($component->effects['download']['content']))->toArray())->toBe([
        ['Ação', 'Descrição', 'Tipo', 'Usuário', 'Data/Hora'],
        ['Criação', 'Mural "Boletim" criado(a)', 'Mural', $admin->name, '01/12/2026 09:05:07'],
    ]);
});

test('exporting to PDF makes the browser download a dated pdf', function () {
    $this->travelTo('2026-12-02 14:30:00');
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Mural "Boletim" criado(a)', 'user_id' => $admin->id]);

    $component = Livewire::test(ActivityLogIndex::class)->call('exportPdf');

    $component->assertFileDownloaded('historico-de-atividades-2026-12-02.pdf', contentType: 'application/pdf');
    expect(base64_decode($component->effects['download']['content']))->toStartWith('%PDF');
});

test('the PDF page prints the Portuguese headers and the dates as day/month/year', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'deleted', 'description' => 'Documento "Edital" excluído(a)', 'user_id' => $admin->id]);
    $log->forceFill(['created_at' => '2026-12-01 09:05:07'])->saveQuietly();
    $service = app(ActivityLogExportService::class);

    $html = view('exports.activity-log-pdf', [
        'headers' => ActivityLogExportService::HEADERS,
        'rows' => $service->rows(ActivityLog::with('user')->get()),
    ])->render();

    expect($html)->toContain('Histórico de Atividades')
        ->toContain('Data/Hora')
        ->toContain('Exclusão')
        ->toContain('01/12/2026 09:05:07');
});

test('the export only contains the records that match the filters on screen', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Criação do Boletim', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'deleted', 'description' => 'Exclusão do Edital', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Criação do Edital', 'user_id' => $admin->id]);

    $component = Livewire::test(ActivityLogIndex::class)
        ->set('search', 'Edital')
        ->call('setActionFilter', 'created')
        ->call('exportExcel');

    $rows = downloadedActivityLogSheet(base64_decode($component->effects['download']['content']))->toArray();
    expect(array_column($rows, 1))->toBe(['Descrição', 'Criação do Edital']);
});

test('the export tells apart the actions of the system from the actions of a removed user', function () {
    actingAsRole('Super Administrador');
    $removed = User::factory()->create(['name' => 'Maria Saiu']);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito por quem saiu', 'user_id' => $removed->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito pelo sistema', 'user_id' => null]);
    $removed->delete();

    $component = Livewire::test(ActivityLogIndex::class)->call('exportExcel');

    $rows = downloadedActivityLogSheet(base64_decode($component->effects['download']['content']))->toArray();
    expect(array_column($rows, 3, 1))->toMatchArray([
        'Feito por quem saiu' => 'Usuário removido',
        'Feito pelo sistema' => 'Sistema',
    ]);
});

test('the Excel export writes text that starts with = as plain text, never as a formula', function () {
    actingAsRole('Super Administrador');
    $author = User::factory()->create(['name' => '=HYPERLINK("http://exemplo.test","clique")']);
    ActivityLog::create(['action' => 'created', 'description' => '=1+1', 'user_id' => $author->id]);

    $component = Livewire::test(ActivityLogIndex::class)->call('exportExcel');

    $sheet = downloadedActivityLogSheet(base64_decode($component->effects['download']['content']));
    expect($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('B2')->getValue())->toBe('=1+1')
        ->and($sheet->getCell('D2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('D2')->getValue())->toBe('=HYPERLINK("http://exemplo.test","clique")');
});

test('exporting is forbidden without the activity-log.view permission', function (string $method) {
    actingAsRole('Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Registro qualquer']);

    Livewire::test(ActivityLogIndex::class)->call($method)->assertForbidden();
})->with([
    'Excel' => 'exportExcel',
    'PDF' => 'exportPdf',
]);
