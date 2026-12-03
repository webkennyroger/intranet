<?php

use App\Livewire\Site\Mural\ArticlesByTag;
use App\Livewire\Site\Mural\MuralIndex;
use App\Livewire\Site\Noticias\NoticiasIndex;
use App\Livewire\Site\Sos\SosIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

/**
 * Comportamento comum às quatro listas de artigos do site (Mural, Notícias,
 * SOS e artigos por tag): curtidas sem consulta extra por card e paginação que
 * não deixa o leitor numa página que deixou de existir.
 *
 * Cada caso: componente, parâmetros do mount, slug da categoria que a lista
 * mostra e quantos artigos cabem numa página.
 */
dataset('site article lists', [
    'mural' => [MuralIndex::class, [], 'mural', 9],
    'notícias' => [NoticiasIndex::class, [], 'noticia', 6],
    'sos' => [SosIndex::class, [], 'sos-dpemt', 9],
    'tag' => [ArticlesByTag::class, ['tag' => 'Mural'], 'mural', 8],
]);

/**
 * Cria artigos publicados na categoria do slug informado, cada um com seu
 * próprio autor, de minuto em minuto a partir de `$minutesAgo` minutos atrás:
 * o de índice 0 é o mais recente.
 *
 * @return Collection<int, Article>
 */
function siteListArticlesIn(string $categorySlug, int $count, int $minutesAgo = 0): Collection
{
    test()->seed(CategorySeeder::class);

    return Article::factory()
        ->count($count)
        ->hasAttached(Category::where('slug', $categorySlug)->first())
        ->sequence(fn ($sequence) => ['published_at' => now()->subMinutes($minutesAgo + $sequence->index)])
        ->create(['is_published' => true]);
}

/**
 * Quantas consultas ao banco a lista faz ao ser montada e desenhada.
 *
 * @param  array<string, mixed>  $parameters
 */
function siteListQueryCount(string $component, array $parameters): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test($component, $parameters);

    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $queries;
}

test('the number of queries does not grow with the number of articles on the page', function (string $component, array $parameters, string $categorySlug) {
    $viewer = User::factory()->create();
    $otherReader = User::factory()->create();
    $this->actingAs($viewer);
    $likedByBoth = fn (Article $article) => $article->likedByUsers()->attach([$viewer->id, $otherReader->id]);

    siteListArticlesIn($categorySlug, 2)->each($likedByBoth);
    $queriesWithTwoArticles = siteListQueryCount($component, $parameters);

    siteListArticlesIn($categorySlug, 4, minutesAgo: 10)->each($likedByBoth);
    $queriesWithSixArticles = siteListQueryCount($component, $parameters);

    expect($queriesWithSixArticles)->toBe($queriesWithTwoArticles);
})->with('site article lists');

test('each card shows how many readers liked the article and whether the reader liked it', function (string $component, array $parameters, string $categorySlug) {
    $viewer = User::factory()->create();
    $this->actingAs($viewer);
    [$liked, $notLiked] = siteListArticlesIn($categorySlug, 2);
    $liked->likedByUsers()->attach([$viewer->id, User::factory()->create()->id]);
    $notLiked->likedByUsers()->attach(User::factory()->create()->id);

    $list = Livewire::test($component, $parameters);

    $list->assertSeeHtmlInOrder(['fa-solid fa-heart', '<span>2</span>', 'fa-regular fa-heart', '<span>1</span>']);
})->with('site article lists');

test('goes back to the last page when the articles of the current page disappear', function (string $component, array $parameters, string $categorySlug, int $perPage) {
    $this->actingAs(User::factory()->create());
    siteListArticlesIn($categorySlug, $perPage + 1);
    $list = Livewire::test($component, $parameters)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2);

    Article::orderBy('published_at')->first()->update(['is_published' => false]);

    $list->call('$refresh')->assertSet('paginators.page', 1);
})->with('site article lists');
