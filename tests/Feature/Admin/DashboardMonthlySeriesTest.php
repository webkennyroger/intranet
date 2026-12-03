<?php

use App\Livewire\Admin\Dashboard;
use App\Models\Article;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * O gráfico "Notícias" fazia uma soma de visualizações e uma contagem de
 * curtidas por mês (24 consultas); agora são duas consultas agrupadas por mês.
 * Os números têm de ser exatamente os de antes: os testes comparam com o
 * cálculo antigo (whereYear/whereMonth, um mês por vez) em dados que incluem os
 * limites de cada mês.
 */
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

/**
 * Dados com os extremos dos meses (primeiro e último segundo), artigos
 * publicados e não, um excluído, curtidas de um usuário removido e de outro
 * tipo de conteúdo, além de datas fora da janela de 12 meses.
 */
function seedMonthlySeriesData(): void
{
    $readers = User::factory()->count(3)->create();
    $removed = User::factory()->create();

    $articles = collect([
        ['2025-07-01 00:00:00', 10],   // primeiro segundo do primeiro mês da janela
        ['2025-06-30 23:59:59', 1000], // um segundo antes da janela
        ['2025-08-31 23:59:59', 5],    // último segundo de agosto
        ['2025-09-01 00:00:00', 7],    // primeiro segundo de setembro
        ['2026-02-28 12:00:00', 3],
        ['2026-02-10 08:00:00', 4],
        ['2026-06-30 23:59:59', 9],    // último segundo do último mês (futuro no mês corrente)
        ['2026-07-01 00:00:00', 2000], // depois da janela
        [null, 500],                   // rascunho sem data
    ])->map(fn (array $row) => Article::factory()->create([
        'is_published' => $row[0] !== null,
        'published_at' => $row[0],
        'views_count' => $row[1],
    ]));

    Article::factory()->create(['is_published' => false, 'published_at' => '2026-02-01 00:00:00', 'views_count' => 11]);
    Article::factory()->create(['is_published' => true, 'published_at' => '2026-03-15 00:00:00', 'views_count' => 99])->delete();

    $liked = $articles[2];
    $rows = [
        [$liked, $readers[0], '2025-07-01 00:00:00'],
        [$liked, $readers[1], '2025-06-30 23:59:59'],
        [$liked, $readers[2], '2025-08-31 23:59:59'],
        [$articles[3], $readers[0], '2025-09-01 00:00:00'],
        [$articles[3], $readers[1], '2026-02-14 10:00:00'],
        [$articles[3], $removed, '2026-02-15 10:00:00'],
        [$articles[4], $readers[0], '2026-06-30 23:59:59'],
        [$articles[4], $readers[1], '2026-07-01 00:00:00'],
    ];

    foreach ($rows as [$article, $user, $at]) {
        DB::table('likes')->insert(['likeable_type' => 'article', 'likeable_id' => $article->id, 'user_id' => $user->id, 'created_at' => $at]);
    }

    DB::table('likes')->insert(['likeable_type' => 'photo_album', 'likeable_id' => 1, 'user_id' => $readers[0]->id, 'created_at' => '2026-02-20 10:00:00']);
    $removed->delete();
}

/**
 * O cálculo de antes da mudança: uma consulta por mês, com whereYear/whereMonth.
 *
 * @return array{views: array<int, int>, likes: array<int, int>}
 */
function referenceMonthlySeries(int $months): array
{
    $views = [];
    $likes = [];

    foreach (range($months - 1, 0) as $monthsAgo) {
        $date = now()->startOfMonth()->subMonths($monthsAgo);
        $views[] = (int) Article::whereYear('published_at', $date->year)->whereMonth('published_at', $date->month)->sum('views_count');
        $likes[] = DB::table('likes')
            ->where('likeable_type', 'article')
            ->whereIn('likeable_id', Article::query()->select('id'))
            ->whereIn('user_id', User::query()->select('id'))
            ->whereYear('created_at', $date->year)
            ->whereMonth('created_at', $date->month)
            ->count();
    }

    return ['views' => $views, 'likes' => $likes];
}

test('the monthly views and likes are exactly what the old month-by-month queries gave', function (int $months) {
    actingAsRole('Administrador');
    seedMonthlySeriesData();
    $expected = referenceMonthlySeries($months);

    $component = Livewire::test(Dashboard::class)->call('setNewsRange', $months);

    expect($component->viewData('newsViewsByMonth'))->toBe($expected['views'])
        ->and($component->viewData('newsLikesByMonth'))->toBe($expected['likes'])
        // Confere que os dados de fato caem em meses diferentes (o teste não é trivial).
        ->and(array_sum($expected['views']))->toBeGreaterThan(0)
        ->and(array_sum($expected['likes']))->toBeGreaterThan(0);
})->with([12, 6]);

test('the monthly figures land in the right months, including the first and last second of a month', function () {
    actingAsRole('Administrador');
    seedMonthlySeriesData();

    $component = Livewire::test(Dashboard::class);

    // Jul/2025 a Jun/2026. Visualizações: jul/25 10, ago/25 5, set/25 7, fev/26 3+4+11, jun/26 9.
    expect($component->viewData('newsViewsByMonth'))->toBe([10, 5, 7, 0, 0, 0, 0, 18, 0, 0, 0, 9])
        // Curtidas (sem o usuário removido, sem o álbum, sem o que cai fora da janela).
        ->and($component->viewData('newsLikesByMonth'))->toBe([1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1]);
});

test('the news chart makes two grouped queries instead of one per month', function () {
    actingAsRole('Administrador');
    seedMonthlySeriesData();
    $component = Livewire::test(Dashboard::class);

    DB::enableQueryLog();
    $component->call('$refresh');
    $queries = collect(DB::getQueryLog())->pluck('query');

    $perMonth = $queries->filter(fn (string $sql) => str_contains($sql, 'strftime(\'%Y\'') || str_contains($sql, 'strftime(\'%m\''));
    $grouped = $queries->filter(fn (string $sql) => str_contains($sql, 'month_key'));

    expect($perMonth)->toBeEmpty()
        ->and($grouped)->toHaveCount(2);
});
