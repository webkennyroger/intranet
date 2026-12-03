<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ClampsPagination;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tela admin "Histórico de Atividades": lista os registros de ActivityLog
 * (quem criou/editou/ativou/excluiu o quê) com busca, filtros e um painel
 * de detalhe por log selecionado.
 */
class ActivityLogIndex extends Component
{
    use ClampsPagination, WithPagination;

    /**
     * Ações possíveis de um log, usadas tanto nas abas de filtro quanto
     * para contar quantos registros existem em cada categoria.
     */
    public const ACTIONS = [
        '' => 'Todos',
        'created' => 'Criações',
        'updated' => 'Atualizações',
        'activated' => 'Ativações',
        'deactivated' => 'Desativações',
        'deleted' => 'Exclusões',
    ];

    public string $search = '';

    public string $actionFilter = '';

    public string $typeFilter = '';

    public string $periodFilter = '';

    public string $userFilter = '';

    /**
     * Intervalo de data customizado, aberto pelo botão "Filtros" — alternativa
     * aos períodos fixos (hoje/semana/mês) quando se precisa de um recorte
     * específico. Os dois precisam estar preenchidos para valer.
     */
    public string $dateFrom = '';

    public string $dateTo = '';

    public ?int $selectedLogId = null;

    /** @var array<int, int> */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedPeriodFilter(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedUserFilter(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function applyDateRange(): void
    {
        $this->validate([
            'dateFrom' => ['required', 'date'],
            'dateTo' => ['required', 'date', 'after_or_equal:dateFrom'],
        ], [], [
            'dateFrom' => 'data inicial',
            'dateTo' => 'data final',
        ]);

        $this->periodFilter = '';
        $this->resetPage();
        $this->selected = [];
        $this->dispatch('close-modal', 'activity-log-filters');
    }

    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
        $this->selected = [];
    }

    public function setActionFilter(string $action): void
    {
        $this->actionFilter = $action;
        $this->resetPage();
        $this->selected = [];
    }

    /**
     * Carrega o registro e só então manda o navegador abrir o modal: assim ele
     * nunca abre vazio nem com o conteúdo do registro visto antes. Um registro
     * que já não existe (excluído por outro admin) não abre nada e avisa.
     */
    public function openDetail(int $logId): void
    {
        if (! ActivityLog::whereKey($logId)->exists()) {
            $this->selectedLogId = null;
            $this->dispatch('toast', title: 'Histórico de Atividades', message: 'Este registro não existe mais.', variant: 'warning');

            return;
        }

        $this->selectedLogId = $logId;
        $this->dispatch('open-modal', 'activity-log-detail');
    }

    public function closeDetail(): void
    {
        $this->selectedLogId = null;
    }

    public function toggleSelectAllOnPage(): void
    {
        $pageIds = $this->listedLogs()->pluck('id')->all();

        if (array_diff($pageIds, $this->selected) === []) {
            $this->selected = array_values(array_diff($this->selected, $pageIds));
        } else {
            $this->selected = array_values(array_unique(array_merge($this->selected, $pageIds)));
        }
    }

    public function deselectAll(): void
    {
        $this->selected = [];
    }

    /**
     * Exclui os registros de log selecionados direto, sem registrar a
     * própria exclusão no histórico — diferente dos outros bulkDelete do
     * admin: aqui o conteúdo excluído É o histórico, então auditar "exclusão
     * de log" dentro do próprio log só adicionaria ruído recursivo.
     */
    public function bulkDelete(): void
    {
        abort_unless(auth()->user()->can('activity-log.delete'), 403);

        $count = ActivityLog::whereIn('id', $this->selected)->count();
        ActivityLog::whereIn('id', $this->selected)->delete();

        $this->selected = [];
        $this->dispatch('toast', title: 'Histórico de Atividades', message: $count.' registro(s) excluído(s) com sucesso.', variant: 'danger');
    }

    /**
     * Exporta os registros que batem com os filtros atuais da tela (busca,
     * tipo, período, usuário e aba de ação) — não só a página atual. A ação
     * devolve uma resposta de download (stream): é o único retorno que o
     * Livewire entrega ao navegador como arquivo.
     */
    public function exportExcel(): StreamedResponse
    {
        abort_unless(auth()->user()->can('activity-log.view'), 403);

        $service = app(ActivityLogExportService::class);
        $bytes = $service->toXlsx($this->exportableLogs($service->xlsxLimit));

        return $this->downloadOf($bytes, 'xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function exportPdf(): StreamedResponse
    {
        abort_unless(auth()->user()->can('activity-log.view'), 403);

        $service = app(ActivityLogExportService::class);
        $bytes = $service->toPdf($this->exportableLogs($service->pdfLimit));

        return $this->downloadOf($bytes, 'pdf', 'application/pdf');
    }

    private function downloadOf(string $bytes, string $extension, string $contentType): StreamedResponse
    {
        $name = 'historico-de-atividades-'.now()->locale('pt_BR')->isoFormat('YYYY-MM-DD').'.'.$extension;

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $name, ['Content-Type' => $contentType]);
    }

    /**
     * Os registros da exportação, lidos aos poucos (500 por consulta) e só até
     * o teto do formato: um histórico grande nunca vai inteiro para a memória.
     * Passando do teto, vão os mais recentes e um aviso diz que o arquivo foi
     * limitado (o download segue normalmente).
     *
     * @return LazyCollection<int, ActivityLog>
     */
    private function exportableLogs(int $limit): LazyCollection
    {
        $query = $this->listedQuery();
        $total = (clone $query)->count();

        if ($total > $limit) {
            $this->dispatch('toast', title: 'Histórico de Atividades', message: 'A exportação foi limitada aos '.number_format($limit, 0, ',', '.').' registros mais recentes (o filtro atual tem '.number_format($total, 0, ',', '.').'). Use os filtros para exportar o restante.', variant: 'warning');
        }

        return $query->with('user')->lazy(500)->take($limit);
    }

    /**
     * A página atual da lista: os filtros da tela mais a aba de ação ativa.
     *
     * @return LengthAwarePaginator<int, ActivityLog>
     */
    private function listedLogs(): LengthAwarePaginator
    {
        return $this->paginateClamped($this->listedQuery()->with('user'), 10);
    }

    /**
     * Os registros que a lista mostra, do mais novo para o mais antigo (o id
     * desempata os registros do mesmo segundo, para a ordem não mudar de uma
     * página para outra).
     *
     * @return Builder<ActivityLog>
     */
    private function listedQuery(): Builder
    {
        return $this->filteredQuery()
            ->when($this->actionFilter !== '', fn (Builder $query) => $query->where('action', $this->actionFilter))
            ->latest()
            ->latest('id');
    }

    /**
     * Os filtros da tela, sem a aba de ação (as abas contam cada ação sobre este resultado).
     *
     * @return Builder<ActivityLog>
     */
    private function filteredQuery(): Builder
    {
        return ActivityLog::query()
            ->when($this->search !== '', fn (Builder $query) => $query->search($this->search))
            ->when($this->typeFilter !== '', fn (Builder $query) => $query->where('subject_type', $this->typeFilter))
            ->when($this->userFilter !== '', fn (Builder $query) => $query->where('user_id', $this->userFilter))
            ->when($this->periodFilter === 'today', fn (Builder $query) => $query->whereDate('created_at', today()))
            ->when($this->periodFilter === 'week', fn (Builder $query) => $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]))
            ->when($this->periodFilter === 'month', fn (Builder $query) => $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year))
            ->when($this->dateFrom !== '' && $this->dateTo !== '', fn (Builder $query) => $query->whereBetween('created_at', [
                "{$this->dateFrom} 00:00:00",
                "{$this->dateTo} 23:59:59",
            ]));
    }

    public function render()
    {
        $logs = $this->listedLogs();

        $tabCounts = collect(self::ACTIONS)->mapWithKeys(fn ($label, $action) => [
            $action => $this->filteredQuery()->when($action !== '', fn (Builder $query) => $query->where('action', $action))->count(),
        ]);

        $userOptions = User::whereIn('id', ActivityLog::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->orderBy('name')
            ->get();

        return view('livewire.admin.activity-log-index', [
            'logs' => $logs,
            'allSelectedOnPage' => $logs->isNotEmpty() && array_diff($logs->pluck('id')->all(), $this->selected) === [],
            'tabCounts' => $tabCounts,
            'typeOptions' => ActivityLog::SUBJECT_LABELS,
            'userOptions' => $userOptions,
            'selectedLog' => $this->selectedLogId ? ActivityLog::with('user')->find($this->selectedLogId) : null,
        ])->layout('layouts.admin', ['title' => 'Histórico de Atividades']);
    }
}
