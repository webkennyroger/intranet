<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ClampsPagination;
use App\Livewire\Concerns\ComputesWeeklyTrend;
use App\Models\Article;
use App\Models\Comment;
use App\Models\ServiceLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

/**
 * Painel inicial do admin: reúne estatísticas e gráficos (artigos, usuários,
 * serviços) de acordo com as permissões do usuário logado.
 */
class Dashboard extends Component
{
    use ClampsPagination, ComputesWeeklyTrend, WithoutUrlPagination, WithPagination;

    /**
     * Quantos meses o gráfico "Notícias" (visitas x curtidas) mostra —
     * alternado pelo próprio card, entre 6 e 12 meses.
     */
    public int $newsRange = 12;

    /**
     * Critério de ordenação da tabela "Últimos Artigos" — alternado pelo
     * próprio card, entre mais recentes e mais visualizados.
     */
    public string $articlesSort = 'recent';

    public function setNewsRange(int $months): void
    {
        $this->newsRange = in_array($months, [6, 12], true) ? $months : 12;
    }

    public function setArticlesSort(string $sort): void
    {
        $this->articlesSort = in_array($sort, ['recent', 'popular'], true) ? $sort : 'recent';
        $this->resetPage('articlesPage');
    }

    /**
     * Isolada num island (ver dashboard.blade.php): precisa estar acessível
     * via $this-> porque islands não têm acesso a variáveis de view vindas
     * de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function recentArticles()
    {
        if (! auth()->user()->can('articles.view')) {
            return collect();
        }

        return $this->paginateClamped(
            Article::with('categories')
                ->withCount(['comments', 'likedByUsers'])
                ->when(
                    $this->articlesSort === 'popular',
                    fn ($query) => $query->orderByDesc('views_count'),
                    fn ($query) => $query->latest('published_at'),
                ),
            5,
            'articlesPage',
        );
    }

    /**
     * Curtidas dos artigos que ainda existem, dadas por usuários que ainda
     * existem. A tabela "likes" é polimórfica e só o "user_id" tem chave
     * estrangeira: excluir um artigo não apaga as curtidas dele, e as de um
     * usuário excluído (soft delete) continuam lá. Sem estes filtros os totais
     * ficariam maiores que a soma da coluna "Curtidas" da tabela, que não conta
     * nenhuma das duas. Os subselects passam pelos models, então respeitam o
     * soft delete.
     */
    private function articleLikes(): QueryBuilder
    {
        return DB::table('likes')
            ->where('likeable_type', (new Article)->getMorphClass())
            ->whereIn('likeable_id', Article::query()->select('id'))
            ->whereIn('user_id', User::query()->select('id'));
    }

    /**
     * Visualizações por mês (soma de "views_count" dos artigos pela data de
     * publicação, publicados ou não, como sempre), numa só consulta agrupada
     * por mês: antes eram 12 somas, uma por mês. O intervalo vai do dia 1 do
     * primeiro mês até o dia 1 do mês seguinte ao último (fim exclusivo), e as
     * datas ficam gravadas como texto "AAAA-MM-DD HH:MM:SS" no fuso do app, então
     * o mês é lido direto do texto.
     *
     * @param  Collection<int, array{label: string, year: int, month: int}>  $months
     * @return array<int, int>
     */
    private function monthlyViews(Collection $months): array
    {
        $totals = Article::query()
            ->where('published_at', '>=', $this->monthsStart($months))
            ->where('published_at', '<', $this->monthsEnd($months))
            ->selectRaw("strftime('%Y-%m', published_at) as month_key, SUM(views_count) as total")
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        return $months->map(fn (array $m) => (int) ($totals[$this->monthKey($m)] ?? 0))->all();
    }

    /**
     * Curtidas por mês (mesmos filtros de articleLikes()), numa só consulta
     * agrupada — ver monthlyViews().
     *
     * @param  Collection<int, array{label: string, year: int, month: int}>  $months
     * @return array<int, int>
     */
    private function monthlyLikes(Collection $months): array
    {
        $totals = $this->articleLikes()
            ->where('created_at', '>=', $this->monthsStart($months))
            ->where('created_at', '<', $this->monthsEnd($months))
            ->selectRaw("strftime('%Y-%m', created_at) as month_key, COUNT(*) as total")
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        return $months->map(fn (array $m) => (int) ($totals[$this->monthKey($m)] ?? 0))->all();
    }

    private function monthKey(array $month): string
    {
        return sprintf('%04d-%02d', $month['year'], $month['month']);
    }

    private function monthsStart(Collection $months): string
    {
        return CarbonImmutable::create($months->first()['year'], $months->first()['month'], 1)->startOfDay()->format('Y-m-d H:i:s');
    }

    private function monthsEnd(Collection $months): string
    {
        return CarbonImmutable::create($months->last()['year'], $months->last()['month'], 1)->addMonth()->startOfDay()->format('Y-m-d H:i:s');
    }

    public function render()
    {
        $user = auth()->user();
        $canViewContent = $user->can('articles.view');
        $canViewUsers = $user->can('users.view');
        $canViewServices = $user->can('services.view');

        // Começa no dia 1: sem isso, em dia 29 a 31 o "subMonths" estoura para o
        // mês seguinte (31/03 menos 1 mês vira 03/03) e o gráfico repete meses.
        $monthLabels = collect(range(11, 0))
            ->map(fn ($monthsAgo) => now()->startOfMonth()->subMonths($monthsAgo))
            ->map(fn ($date) => ['label' => ucfirst($date->locale('pt_BR')->isoFormat('MMM')), 'year' => $date->year, 'month' => $date->month]);

        $newsMonthLabels = $monthLabels->slice(-$this->newsRange)->values();

        $emptyTrend = $this->emptyWeeklyTrend();

        return view('livewire.admin.dashboard', [
            'canViewContent' => $canViewContent,
            'canViewUsers' => $canViewUsers,
            'canViewServices' => $canViewServices,

            'likesTrend' => $canViewContent ? $this->weeklyTrend($this->articleLikes(), 'created_at') : $emptyTrend,

            'publishedArticles' => $canViewContent ? Article::published()->count() : 0,
            'draftArticles' => $canViewContent ? Article::where('is_published', false)->count() : 0,
            'totalLikes' => $canViewContent ? $this->articleLikes()->count() : 0,
            'recentComments' => $canViewContent ? Comment::with(['author', 'article'])->latest()->take(10)->get() : collect(),

            'newsMonthLabels' => $newsMonthLabels->pluck('label')->all(),
            'newsViewsByMonth' => $canViewContent ? $this->monthlyViews($newsMonthLabels) : [],
            'newsLikesByMonth' => $canViewContent ? $this->monthlyLikes($newsMonthLabels) : [],
            'newsRange' => $this->newsRange,

            'totalUsers' => $canViewUsers ? User::count() : 0,

            'activeServices' => $canViewServices ? ServiceLink::where('is_active', true)->count() : 0,
        ])->layout('layouts.admin', ['title' => 'Painel']);
    }
}
