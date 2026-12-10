<?php

use App\Livewire\Site\Home\HomeIndex;
use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

/**
 * Quantas consultas ao banco uma visita à Início faz.
 */
function homePageQueryCount(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    test()->get(route('inicio'))->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * Estado do botão de curtir que chama a ação informada (ex.: "toggleLike(5)"):
 * "solid" (curtido por quem vê) ou "regular" (não curtido) e a contagem de
 * curtidas ao lado do coração.
 *
 * @return array{0: ?string, 1: ?int}
 */
function homeLikeButton(string $html, string $action): array
{
    preg_match('/wire:click(?:\.stop)?="'.preg_quote($action, '/').'".*?fa-(solid|regular) fa-heart"><\/i>\s*(\d+)\s*<\/button>/s', $html, $match);

    return [$match[1] ?? null, isset($match[2]) ? (int) $match[2] : null];
}

test('a logged-in user can view the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertStatus(200)
        ->assertSeeLivewire(HomeIndex::class);
});

test('the home page shows the latest published article as the headline', function () {
    $user = User::factory()->create();
    Article::factory()->create(['title' => 'Rascunho não publicado', 'is_published' => false]);
    Article::factory()->create([
        'title' => 'Notícia mais recente',
        'is_published' => true,
        'published_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertSee('Notícia mais recente')
        ->assertDontSee('Rascunho não publicado');
});

test('the home page shows published photo albums with their photo count', function () {
    $user = User::factory()->create();
    $album = PhotoAlbum::factory()->create(['title' => 'Álbum Publicado', 'is_published' => true]);
    Photo::factory()->count(5)->create(['photo_album_id' => $album->id]);
    PhotoAlbum::factory()->create(['title' => 'Álbum Rascunho', 'is_published' => false]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertSee('Álbum Publicado')
        ->assertSee('5 Fotos')
        ->assertDontSee('Álbum Rascunho');
});

test('the home page shows the next upcoming published event', function () {
    $user = User::factory()->create();
    Event::factory()->create(['title' => 'Evento Passado', 'starts_at' => now()->subDays(5), 'ends_at' => now()->subDays(5)]);
    Event::factory()->create(['title' => 'Próximo Evento Real', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertSee('Próximo Evento Real')
        ->assertDontSee('Evento Passado');
});

test('the home page still shows an event scheduled earlier today, even after its start time has passed', function () {
    $user = User::factory()->create();
    Event::factory()->create([
        'title' => 'Evento De Hoje Mais Cedo',
        'starts_at' => today(),
        'ends_at' => today()->addHour(),
    ]);
    Event::factory()->create(['title' => 'Evento De Ontem', 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertSee('Evento De Hoje Mais Cedo')
        ->assertDontSee('Evento De Ontem');
});

test('the home page shows the current month\'s published birthday banner image', function () {
    $user = User::factory()->create();
    $banner = BirthdayBanner::factory()->create(['month' => now()->month, 'is_published' => true]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertSee($banner->imageUrl(), false);
});

test('the home page does not show the birthdays section when no banner is published', function () {
    $user = User::factory()->create();
    BirthdayBanner::factory()->create(['month' => now()->month, 'is_published' => false]);

    $this->actingAs($user)
        ->get(route('inicio'))
        ->assertDontSee('Aniversariantes de');
});

test('articles already shown in Em Destaque do not also appear in Últimas Notícias', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $noticia = Category::firstOrCreate(['slug' => 'noticia'], ['name' => 'Notícia']);
    $mural = Category::firstOrCreate(['slug' => 'mural'], ['name' => 'Mural']);

    Article::factory()->create(['title' => 'Manchete', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($noticia)->create(['title' => 'Notícia Destaque', 'is_published' => true, 'published_at' => now()->subMinute()]);
    Article::factory()->hasAttached($mural)->create(['title' => 'Mural Destaque', 'is_published' => true, 'published_at' => now()->subMinutes(2)]);
    Article::factory()->create(['title' => 'Notícia Comum', 'is_published' => true, 'published_at' => now()->subMinutes(3)]);

    $component = Livewire::test(HomeIndex::class);
    $latestNews = $component->viewData('latestNewsSlides')->flatten(1);

    expect($latestNews->pluck('title')->all())
        ->toBe(['Notícia Comum'])
        ->and($latestNews->pluck('title'))->not->toContain('Notícia Destaque', 'Mural Destaque');
});

test('the Em Destaque headline card links to the article show page', function () {
    $user = User::factory()->create();
    $article = Article::factory()->create(['title' => 'Manchete do Dia', 'is_published' => true, 'published_at' => now()]);

    $response = $this->actingAs($user)->get(route('inicio'));

    $response->assertSee('href="'.route('mural.show', $article).'"', false);
});

test('toggling the like button likes and unlikes the headline article', function () {
    $user = User::factory()->create();
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()]);

    $this->actingAs($user);

    Livewire::test(HomeIndex::class)->call('toggleLike', $article->id);
    expect($article->isLikedBy($user))->toBeTrue();

    Livewire::test(HomeIndex::class)->call('toggleLike', $article->id);
    expect($article->isLikedBy($user))->toBeFalse();
});

test('liking an unpublished article or album via the home page is rejected', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $draftArticle = Article::factory()->create(['is_published' => false]);
    $draftAlbum = PhotoAlbum::factory()->create(['is_published' => false]);

    Livewire::test(HomeIndex::class)->call('toggleLike', $draftArticle->id)->assertStatus(404);
    Livewire::test(HomeIndex::class)->call('toggleAlbumLike', $draftAlbum->id)->assertStatus(404);

    expect($draftArticle->isLikedBy($user))->toBeFalse()
        ->and($draftAlbum->isLikedBy($user))->toBeFalse();
});

test('clicking an event of the home carousel opens a modal with the details of that event', function () {
    $category = EventCategory::factory()->create(['name' => 'Formação Continuada']);
    $event = Event::factory()->create([
        'title' => 'Seminário De Atualização',
        'description' => 'Descrição completa do seminário para a modal.',
        'location' => 'Auditório Central',
        'event_category_id' => $category->id,
        'starts_at' => now()->addDays(3),
        'ends_at' => now()->addDays(3)->addHours(2),
    ]);
    $past = Event::factory()->create(['title' => 'Evento Que Já Passou', 'starts_at' => now()->subDays(5), 'ends_at' => now()->subDays(5)]);

    $this->actingAs(User::factory()->create())
        ->get(route('inicio'))
        ->assertOk()
        ->assertSeeHtml("detail: 'event-{$event->id}'")
        ->assertSeeHtml('aria-modal="true"')
        ->assertSee('Descrição completa do seminário para a modal.')
        ->assertSee('Auditório Central')
        ->assertSee('Formação Continuada')
        ->assertDontSeeHtml("detail: 'event-{$past->id}'");
});

test('the home page runs the same number of queries however many events it lists', function () {
    $this->actingAs(User::factory()->create());
    $category = EventCategory::factory()->create();
    Event::factory()->count(2)->create(['event_category_id' => $category->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)]);
    $this->get(route('inicio'));

    $withFewEvents = homePageQueryCount();
    Event::factory()->count(5)->create(['event_category_id' => EventCategory::factory(), 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)]);
    $withManyEvents = homePageQueryCount();

    expect($withManyEvents)->toBe($withFewEvents);
});

test('the home page runs the same number of queries however many articles it lists', function () {
    $this->actingAs(User::factory()->create());
    Article::factory()->count(3)->create(['is_published' => true, 'published_at' => now()->subHour()]);
    $this->get(route('inicio'));

    $withFewArticles = homePageQueryCount();
    Article::factory()->count(10)->create(['is_published' => true, 'published_at' => now()->subHour()]);
    $withManyArticles = homePageQueryCount();

    expect($withManyArticles)->toBe($withFewArticles);
});

test('the home page shows the like count and the liked state of the headline, the highlighted news and the latest news', function () {
    $viewer = User::factory()->create();
    $noticia = Category::firstOrCreate(['slug' => 'noticia'], ['name' => 'Notícia']);
    $headline = Article::factory()->create(['is_published' => true, 'published_at' => now()]);
    $highlightedNews = Article::factory()->hasAttached($noticia)->create(['is_published' => true, 'published_at' => now()->subMinute()]);
    $latestNews = Article::factory()->create(['is_published' => true, 'published_at' => now()->subHour()]);
    $headline->likedByUsers()->attach([$viewer->id, User::factory()->create()->id]);
    $highlightedNews->likedByUsers()->attach($viewer->id);
    $latestNews->likedByUsers()->attach(User::factory()->create()->id);

    $html = $this->actingAs($viewer)->get(route('inicio'))->getContent();

    expect(homeLikeButton($html, "toggleLike({$headline->id})"))->toBe(['solid', 2])
        ->and(homeLikeButton($html, "toggleLike({$highlightedNews->id})"))->toBe(['solid', 1])
        ->and(homeLikeButton($html, "toggleLike({$latestNews->id})"))->toBe(['regular', 1]);
});

test('the home page shows the latest album with a solid heart when the viewer liked it', function () {
    $viewer = User::factory()->create();
    $album = PhotoAlbum::factory()->create(['is_published' => true]);
    $album->likedByUsers()->attach([$viewer->id, User::factory()->create()->id]);

    $html = $this->actingAs($viewer)->get(route('inicio'))->getContent();

    expect(homeLikeButton($html, "toggleAlbumLike({$album->id})"))->toBe(['solid', 2]);
});

test('the home page shows the latest album with a regular heart when only other users liked it', function () {
    $album = PhotoAlbum::factory()->create(['is_published' => true]);
    $album->likedByUsers()->attach(User::factory()->count(3)->create()->modelKeys());

    $html = $this->actingAs(User::factory()->create())->get(route('inicio'))->getContent();

    expect(homeLikeButton($html, "toggleAlbumLike({$album->id})"))->toBe(['regular', 3]);
});

test('the home page writes its dates in Portuguese even when the app locale is not Portuguese', function () {
    app()->setLocale('en');
    $this->travelTo('2026-03-15 10:00:00');
    Event::factory()->create(['title' => 'Seminário Jurídico', 'starts_at' => '2026-04-07 09:00:00', 'ends_at' => '2026-04-07 11:30:00']);
    BirthdayBanner::factory()->create(['month' => 3, 'is_published' => true]);

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertSee('Domingo, 15 de março de 2026')
        ->assertSeeHtml('>ABR</span>')
        ->assertSee('09h00 às 11h30')
        ->assertDontSee('Sunday')
        ->assertDontSee('March');
    expect($response->getContent())->toMatch('/Aniversariantes de\s+março/');
});

test('the home page still renders when the featured articles were written by a deleted user', function () {
    $noticia = Category::firstOrCreate(['slug' => 'noticia'], ['name' => 'Notícia']);
    $mural = Category::firstOrCreate(['slug' => 'mural'], ['name' => 'Mural']);
    $author = User::factory()->create(['name' => 'Maria Autora']);
    Article::factory()->create(['author_id' => $author->id, 'title' => 'Manchete de quem saiu', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($noticia)->create(['author_id' => $author->id, 'title' => 'Notícia de quem saiu', 'is_published' => true, 'published_at' => now()->subMinute()]);
    Article::factory()->hasAttached($mural)->create(['author_id' => $author->id, 'title' => 'Mural de quem saiu', 'is_published' => true, 'published_at' => now()->subMinutes(2)]);
    $author->delete();

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertOk()
        ->assertSee('Manchete de quem saiu')
        ->assertSee('Notícia de quem saiu')
        ->assertSee('Mural de quem saiu')
        ->assertDontSee('Maria Autora');
});

test('the home page links the registration of an event only when the link is http or https', function (string $link) {
    Event::factory()->create(['title' => 'Evento Com Inscrição', 'link' => $link]);

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertSee('Realizar Inscrição')
        ->assertSee('href="'.$link.'"', false);
})->with([
    'https' => 'https://exemplo.mt.def.br/inscricao',
    'http' => 'http://exemplo.mt.def.br/inscricao',
]);

test('the home page does not render the registration button of an event whose link is not http or https', function (string $link) {
    Event::factory()->create(['title' => 'Evento Com Link Estranho', 'link' => $link]);

    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertSee('Evento Com Link Estranho')
        ->assertDontSee('Realizar Inscrição')
        ->assertDontSee($link, false);
})->with([
    'javascript scheme' => 'javascript:alert(document.cookie)',
    'data scheme' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
    'text without a scheme' => 'exemplo.mt.def.br/inscricao',
]);

test('the Notícia highlight is not the headline when the headline itself is a Notícia', function () {
    $this->actingAs(User::factory()->create());
    $noticia = Category::firstOrCreate(['slug' => 'noticia'], ['name' => 'Notícia']);
    Article::factory()->hasAttached($noticia)->create(['title' => 'Manchete que é Notícia', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached($noticia)->create(['title' => 'Notícia Seguinte', 'is_published' => true, 'published_at' => now()->subMinute()]);

    $component = Livewire::test(HomeIndex::class);

    expect($component->viewData('headline')->title)->toBe('Manchete que é Notícia')
        ->and($component->viewData('highlighted')->pluck('title')->all())->toBe(['Notícia Seguinte']);
});

test('an article in both the Notícia and Mural categories fills only one Em Destaque card', function () {
    $this->actingAs(User::factory()->create());
    $noticia = Category::firstOrCreate(['slug' => 'noticia'], ['name' => 'Notícia']);
    $mural = Category::firstOrCreate(['slug' => 'mural'], ['name' => 'Mural']);
    Article::factory()->create(['title' => 'Manchete Avulsa', 'is_published' => true, 'published_at' => now()]);
    Article::factory()->hasAttached([$noticia, $mural])->create(['title' => 'Notícia e Mural', 'is_published' => true, 'published_at' => now()->subMinute()]);
    Article::factory()->hasAttached($mural)->create(['title' => 'Só Mural', 'is_published' => true, 'published_at' => now()->subMinutes(2)]);

    $highlighted = Livewire::test(HomeIndex::class)->viewData('highlighted');

    expect($highlighted->pluck('title')->all())->toBe(['Notícia e Mural', 'Só Mural']);
});
