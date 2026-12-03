<?php

use App\Livewire\Admin\Dashboard;
use App\Models\Article;
use App\Models\Comment;
use App\Models\PhotoAlbum;
use App\Models\ServiceLink;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

// Alguns testes trocam o idioma do Carbon para provar que o Painel não depende dele.
afterEach(fn () => Carbon::setLocale('pt_BR'));

/**
 * Artigos "Artigo 1" a "Artigo 7", todos publicados: o 7 é o mais recente e o 1
 * o mais visto, então "Recentes" lista 7, 6, 5, 4, 3 | 2, 1 e "Mais vistos" 1, 2, 3, 4, 5 | 6, 7.
 */
function publishedArticlesForTheLatestList(): void
{
    foreach (range(1, 7) as $number) {
        Article::factory()->create([
            'title' => "Artigo {$number}",
            'is_published' => true,
            'published_at' => now()->subDays(10 - $number),
            'views_count' => (8 - $number) * 100,
        ]);
    }
}

test('an Administrador sees the article and service counts of the panel', function () {
    actingAsRole('Administrador');
    Article::factory()->count(2)->create(['is_published' => true, 'published_at' => now()->subDay()]);
    Article::factory()->create(['is_published' => true, 'published_at' => now()->addWeek()]);
    Article::factory()->count(2)->create(['is_published' => false]);
    ServiceLink::factory()->count(3)->create();
    ServiceLink::factory()->create(['is_active' => false]);

    $component = Livewire::test(Dashboard::class);

    expect($component->viewData('publishedArticles'))->toBe(2)
        ->and($component->viewData('draftArticles'))->toBe(2)
        ->and($component->viewData('activeServices'))->toBe(3);
    $component->assertSee('2 rascunho(s) pendente(s)');
});

test('a Super Administrador also sees the user count, without the deleted users', function () {
    actingAsRole('Super Administrador');
    $existingUsers = User::count();
    User::factory()->count(2)->create();
    User::factory()->create()->delete();

    $component = Livewire::test(Dashboard::class);

    expect($component->viewData('totalUsers'))->toBe($existingUsers + 2);
    $component->assertSee('Total de Usuários');
});

test('the like figures only count likes on articles that still exist from users that still exist', function () {
    $this->travelTo('2026-12-02 10:00:00');
    actingAsRole('Administrador');
    $first = User::factory()->create();
    $second = User::factory()->create();
    $removedUser = User::factory()->create();
    $kept = Article::factory()->create();
    $other = Article::factory()->create();
    $deleted = Article::factory()->create();
    $album = PhotoAlbum::factory()->create();

    foreach ([$first, $second, $removedUser] as $user) {
        $kept->likedByUsers()->attach($user);
    }
    $other->likedByUsers()->attach($first);
    $deleted->likedByUsers()->attach([$first->id, $second->id]);
    $album->likedByUsers()->attach($first);
    $deleted->delete();
    $removedUser->delete();

    $component = Livewire::test(Dashboard::class);

    expect($component->viewData('totalLikes'))->toBe(3)
        ->and(array_sum($component->viewData('newsLikesByMonth')))->toBe(3)
        ->and(Arr::last($component->viewData('likesTrend')['values']))->toBe(3);
});

test('the news chart labels the last twelve months in Portuguese, one per month, even on the 31st', function () {
    $this->travelTo('2026-03-31 10:00:00');
    actingAsRole('Administrador');

    $component = Livewire::test(Dashboard::class);

    expect($component->viewData('newsMonthLabels'))->toBe(['Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez', 'Jan', 'Fev', 'Mar']);

    $component->call('setNewsRange', 6);

    expect($component->viewData('newsMonthLabels'))->toBe(['Out', 'Nov', 'Dez', 'Jan', 'Fev', 'Mar']);
});

test('the news chart month names do not depend on the language of the app', function () {
    $this->travelTo('2026-06-15 10:00:00');
    actingAsRole('Administrador');
    Carbon::setLocale('en');

    $component = Livewire::test(Dashboard::class);

    expect($component->viewData('newsMonthLabels'))->toBe(['Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun']);
});

test('the news chart adds up the views and the likes of each month', function () {
    $this->travelTo('2026-03-31 10:00:00');
    actingAsRole('Administrador');
    $reader = User::factory()->create();
    $article = Article::factory()->create(['is_published' => true, 'published_at' => '2026-03-10 08:00:00', 'views_count' => 40]);
    Article::factory()->create(['is_published' => true, 'published_at' => '2026-03-02 08:00:00', 'views_count' => 2]);
    Article::factory()->create(['is_published' => true, 'published_at' => '2026-01-15 08:00:00', 'views_count' => 7]);
    $otherReader = User::factory()->create();
    DB::table('likes')->insert([
        ['likeable_type' => 'article', 'likeable_id' => $article->id, 'user_id' => $reader->id, 'created_at' => '2026-02-20 10:00:00'],
        ['likeable_type' => 'article', 'likeable_id' => $article->id, 'user_id' => $otherReader->id, 'created_at' => '2026-03-05 10:00:00'],
    ]);

    $component = Livewire::test(Dashboard::class);

    // Abr/2025 a Mar/2026: os números de janeiro, fevereiro e março ficam nas três últimas posições.
    expect($component->viewData('newsViewsByMonth'))->toBe([0, 0, 0, 0, 0, 0, 0, 0, 0, 7, 0, 42])
        ->and($component->viewData('newsLikesByMonth'))->toBe([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]);
});

test('the bar chart shows zero for a series that has fewer values than labels', function () {
    $html = Blade::render('<x-admin.grouped-bar-chart :labels="$labels" :series="$series" />', [
        'labels' => ['Jan', 'Fev'],
        'series' => [['label' => 'Visitas', 'color' => '#06B6D4', 'values' => [7]]],
    ]);

    expect($html)->toContain('>7</span>')
        ->toContain('>0</span>');
});

test('the latest articles island pages through the articles and sorts them on request', function () {
    actingAsRole('Administrador');
    publishedArticlesForTheLatestList();

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['Artigo 7', 'Artigo 6', 'Artigo 5', 'Artigo 4', 'Artigo 3'])
        ->assertDontSee('Artigo 2')
        ->call('gotoPage', 2, 'articlesPage')
        ->assertSeeInOrder(['Artigo 2', 'Artigo 1'])
        ->assertDontSee('Artigo 7')
        ->call('setArticlesSort', 'popular')
        ->assertSet('paginators.articlesPage', 1)
        ->assertSeeInOrder(['Artigo 1', 'Artigo 2', 'Artigo 3', 'Artigo 4', 'Artigo 5'])
        ->assertDontSee('Artigo 6');
});

test('the latest articles island ignores a sort option it does not know', function () {
    actingAsRole('Administrador');
    publishedArticlesForTheLatestList();

    Livewire::test(Dashboard::class)
        ->call('setArticlesSort', 'popular')
        ->call('setArticlesSort', 'qualquer-coisa')
        ->assertSet('articlesSort', 'recent')
        ->assertSeeInOrder(['Artigo 7', 'Artigo 6']);
});

test('the latest articles island goes back to the last page when its page no longer exists', function () {
    actingAsRole('Administrador');
    publishedArticlesForTheLatestList();
    $component = Livewire::test(Dashboard::class)->call('gotoPage', 2, 'articlesPage');

    Article::whereIn('title', ['Artigo 1', 'Artigo 2'])->delete();
    $component->call('$refresh')
        ->assertSet('paginators.articlesPage', 1)
        ->assertSeeInOrder(['Artigo 7', 'Artigo 6', 'Artigo 5', 'Artigo 4', 'Artigo 3'])
        ->assertDontSee('Nenhum artigo publicado ainda.');
});

test('the panel keeps working when an article, a comment or its author were deleted', function () {
    actingAsRole('Administrador');
    $author = User::factory()->create(['name' => 'Maria Autora']);
    $commenter = User::factory()->create(['name' => 'Carlos Comentarista']);
    $article = Article::factory()->create(['author_id' => $author->id, 'title' => 'Artigo do autor excluído', 'is_published' => true, 'published_at' => now()]);
    Comment::factory()->create(['article_id' => $article->id, 'author_id' => $commenter->id, 'body' => 'Comentário de quem saiu']);
    $author->delete();
    $commenter->delete();

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Artigo do autor excluído')
        ->assertSee('Comentário de quem saiu')
        ->assertSee('Usuário removido')
        ->assertDontSee('Maria Autora')
        ->assertDontSee('Carlos Comentarista');
});

test('the recent comments show how long ago they were written in Portuguese', function () {
    $this->travelTo('2026-12-02 12:00:00');
    actingAsRole('Administrador');
    Carbon::setLocale('en');
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()]);
    $comment = Comment::factory()->create(['article_id' => $article->id, 'body' => 'Comentário recente']);
    $comment->forceFill(['created_at' => now()->subHours(2)])->saveQuietly();

    Livewire::test(Dashboard::class)
        ->assertSee('Comentário recente')
        ->assertSee('há 2 horas');
});

test('a user without access to the admin area is forbidden from the panel', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertForbidden();
});
