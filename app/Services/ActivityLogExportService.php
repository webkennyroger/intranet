<?php

namespace App\Services;

use App\Models\ActivityLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Generator;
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
     * Tetos de linhas por arquivo: o histórico nunca é lido inteiro para a
     * memória, e o PDF (DomPDF monta o HTML todo antes de gerar) e o Excel
     * (PhpSpreadsheet guarda cada célula na memória) estouram o limite do PHP
     * com um histórico grande. Quem passa do teto recebe os registros mais
     * recentes e um aviso para refinar os filtros.
     */
    public function __construct(
        public readonly int $pdfLimit = 5000,
        public readonly int $xlsxLimit = 20000,
    ) {}

    /**
     * @param  iterable<int, ActivityLog>  $logs
     * @return array<int, array<int, string>>
     */
    public function rows(iterable $logs): array
    {
        return iterator_to_array($this->lazyRows($logs), preserve_keys: false);
    }

    /**
     * Uma linha por vez, para o Excel não precisar de uma cópia da lista inteira.
     *
     * @param  iterable<int, ActivityLog>  $logs
     * @return Generator<int, array<int, string>>
     */
    private function lazyRows(iterable $logs): Generator
    {
        foreach ($logs as $log) {
            yield [
                $log->action_label,
                $log->description,
                $log->subject_label,
                $log->user_name,
                $log->created_at->locale('pt_BR')->isoFormat('DD/MM/YYYY HH:mm:ss'),
            ];
        }
    }

    /**
     * Toda célula é gravada como texto: no preenchimento automático, um texto
     * que começa com "=" (um nome de usuário, por exemplo) viraria uma fórmula
     * que o Excel executa ao abrir o arquivo.
     *
     * @param  iterable<int, ActivityLog>  $logs
     */
    public function toXlsx(iterable $logs): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $rowIndex = 0;
        foreach ((function () use ($logs) {
            yield self::HEADERS;
            yield from $this->lazyRows($logs);
        })() as $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $sheet->setCellValueExplicit([$columnIndex + 1, $rowIndex + 1], $value, DataType::TYPE_STRING);
            }
            $rowIndex++;
        }

        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');

        return ob_get_clean();
    }

    /**
     * @param  iterable<int, ActivityLog>  $logs
     */
    public function toPdf(iterable $logs): string
    {
        return Pdf::loadView('exports.activity-log-pdf', [
            'headers' => self::HEADERS,
            'rows' => $this->rows($logs),
        ])->output();
    }
}
