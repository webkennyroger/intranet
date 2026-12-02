<?php

namespace App\Services;

use App\Models\ActivityLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Monta os arquivos de exportação (Excel e PDF) do Histórico de Atividades,
 * a partir dos mesmos registros já filtrados na tela. Os registros chegam com
 * a relação `user` carregada (with), como na listagem.
 */
class ActivityLogExportService
{
    public const HEADERS = ['Ação', 'Descrição', 'Tipo', 'Usuário', 'Data/Hora'];

    /**
     * @return array<int, array<int, string>>
     */
    public function rows(Collection $logs): array
    {
        return $logs->map(fn (ActivityLog $log) => [
            $log->action_label,
            $log->description,
            $log->subject_label,
            $log->user_name,
            $log->created_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm:ss'),
        ])->all();
    }

    /**
     * Toda célula é gravada como texto: no preenchimento automático, um texto
     * que começa com "=" (um nome de usuário, por exemplo) viraria uma fórmula
     * que o Excel executa ao abrir o arquivo.
     */
    public function toXlsx(Collection $logs): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ([self::HEADERS, ...$this->rows($logs)] as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $sheet->setCellValueExplicit([$columnIndex + 1, $rowIndex + 1], $value, DataType::TYPE_STRING);
            }
        }

        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');

        return ob_get_clean();
    }

    public function toPdf(Collection $logs): string
    {
        return Pdf::loadView('exports.activity-log-pdf', [
            'headers' => self::HEADERS,
            'rows' => $this->rows($logs),
        ])->output();
    }
}
