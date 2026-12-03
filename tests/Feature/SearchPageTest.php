<?php

use App\Livewire\Site\Search\SearchIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Event;
use App\Models\ForumTopic;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

/*
 * Busca do site (formulário do cabeçalho, rota "search"): procura o termo só
 * nos conteúdos que as páginas do site já mostram ao usuário comum — Mural,
 * Notícias, SOS DPEMT, Documentos, Eventos, Capacitações e tópicos do Fórum —,
 * com até 5 resultados por grupo e o termo sempre tratado como texto puro.
 */

/**
 * Artigo publicado numa categoria (criada na hora, se ainda não existir).
 *
 * @param  array<string, mixed>  $attributes
 */
function searchPublishedArticleIn(string $categorySlug, array $attributes = []): Article
{
    $category = Category::firstOrCreate(['slug' => $categorySlug], ['name' => Str::headline($categorySlug)]);

    return Article::factory()->hasAttached($category)->create([
        'is_published' => true,
        'published_at' => now()->subMinute(),
        ...$attributes,
    ]);
}

/**
 * Cria $count registros de cada módulo pesquisável (com a pasta/o autor
 * preenchidos) cujo título traz o termo informado.
 */
function searchSeedEveryModule(string $term, int $count): void
{
    foreach (range(1, $count) as $number) {
        searchPublishedArticleIn('mural', ['title' => "Mural {$term} {$number}"]);
        searchPublishedArticleIn('noticia', ['title' => "Notícia {$term} {$number}"]);
        searchPublishedArticleIn('sos-dpemt', ['title' => "SOS {$term} {$number}"]);
        Document::factory()->create(['title' => "Documento {$term} {$number}", 'document_category_id' => DocumentCategory::factory()->create()->id]);
        Event::factory()->create(['title' => "Evento {$term} {$number}"]);
        Training::factory()->create(['title' => "Curso {$term} {$number}", 'training_category_id' => TrainingCategory::factory()->create()->id]);
        ForumTopic::factory()->create(['title' => "Tópico {$term} {$number}"]);
    }
}

/**
 * Quantas consultas ao banco uma visita à busca com o termo faz.
 */
function searchPageQueryCount(string $term): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    test()->get(route('search', ['q' => $term]))->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

dataset('article groups of the search', [
    'mural' => ['mural', 'Mural'],
    'noticia' => ['noticia', 'Notícias'],
    'sos-dpemt' => ['sos-dpemt', 'SOS DPEMT'],
]);

dataset('terms too short to search', [
    'no term' => [''],
    'a single character' => ['a'],
    'a single character between spaces' => ['  a  '],
]);

dataset('search terms taken literally', [
    'percent sign' => ['100%', 'Meta de 100% atingida', 'Meta de 1000 atingida'],
    'underscore' => ['o_B', 'Plano_B definido', 'PlanoXB definido'],
    'exclamation mark' => ['Atenção!', 'Atenção! Prazo vencido', 'Atenção prazo vencido'],
    'backslash' => ['C:\\Dados', 'Pasta C:\\Dados', 'Pasta C:Dados'],
]);

test('a guest is redirected to login from the search page', function () {
    $this->get(route('search', ['q' => 'documento']))->assertRedirect(route('login'));
});

test('asks for at least 2 characters and does not query the content tables for a short term', function (string $term) {
    DB::enableQueryLog();

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => $term]));

    $contentQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => Str::contains($sql, ['"articles"', '"documents"', '"events"', '"trainings"', '"forum_topics"']));
    $response->assertOk()->assertSee('Digite pelo menos 2 caracteres');
    expect($contentQueries)->toBeEmpty();
})->with('terms too short to search');

test('searches as soon as the term has 2 characters', function () {
    Document::factory()->create(['title' => 'Ofício de ajuste']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'ofício']));

    $response->assertSee('Ofício de ajuste')
        ->assertDontSee('Digite pelo menos 2 caracteres');
});

test('lists a published article under the group of its category', function (string $slug, string $label) {
    $article = searchPublishedArticleIn($slug, ['title' => 'Reforma do prédio sede']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'prédio']));

    $response->assertSee('Reforma do prédio sede')
        ->assertSee('Ver tudo em '.$label)
        ->assertSeeHtml('href="'.route('mural.show', $article).'"');
    collect(['Mural', 'Notícias', 'SOS DPEMT'])->reject($label)
        ->each(fn (string $otherLabel) => $response->assertDontSee('Ver tudo em '.$otherLabel));
})->with('article groups of the search');

test('does not list drafts, scheduled articles or articles outside the Mural, Notícias and SOS categories', function () {
    searchPublishedArticleIn('mural', ['title' => 'Planejamento visível']);
    searchPublishedArticleIn('mural', ['title' => 'Planejamento rascunho', 'is_published' => false]);
    searchPublishedArticleIn('mural', ['title' => 'Planejamento agendado', 'published_at' => now()->addDay()]);
    searchPublishedArticleIn('outra-categoria', ['title' => 'Planejamento de outra categoria']);
    Article::factory()->create(['title' => 'Planejamento sem categoria', 'is_published' => true, 'published_at' => now()->subMinute()]);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'planejamento']));

    $response->assertSee('Planejamento visível')
        ->assertDontSee('Planejamento rascunho')
        ->assertDontSee('Planejamento agendado')
        ->assertDontSee('Planejamento de outra categoria')
        ->assertDontSee('Planejamento sem categoria');
});

test('lists a matching document under Documentos', function () {
    Document::factory()->create(['title' => 'Resolução sobre teletrabalho']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'teletrabalho']));

    $response->assertSee('Resolução sobre teletrabalho')
        ->assertSee('Ver tudo em Documentos');
});

test('lists a matching event under Eventos', function () {
    Event::factory()->create(['title' => 'Congresso de prerrogativas']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'prerrogativas']));

    $response->assertSee('Congresso de prerrogativas')
        ->assertSee('Ver tudo em Eventos');
});

test('lists a matching training under Capacitações', function () {
    Training::factory()->create(['title' => 'Curso de oratória forense']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'oratória']));

    $response->assertSee('Curso de oratória forense')
        ->assertSee('Ver tudo em Capacitações');
});

test('lists a matching forum topic under Fórum, linking to the topic', function () {
    $topic = ForumTopic::factory()->create(['title' => 'Dúvida sobre o recesso forense']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'recesso']));

    $response->assertSee('Dúvida sobre o recesso forense')
        ->assertSee('Ver tudo em Fórum')
        ->assertSeeHtml('href="'.route('forum.show', $topic).'"');
});

test('does not list documents, events or trainings that are not published', function () {
    Document::factory()->create(['title' => 'Plano rascunho do documento', 'is_published' => false]);
    Event::factory()->create(['title' => 'Plano rascunho do evento', 'is_published' => false]);
    Training::factory()->create(['title' => 'Plano rascunho do curso', 'is_published' => false]);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'rascunho']));

    $response->assertDontSee('Plano rascunho do documento')
        ->assertDontSee('Plano rascunho do evento')
        ->assertDontSee('Plano rascunho do curso')
        ->assertSee('Nenhum resultado encontrado');
});

test('finds each kind of content by its summary or description, not only by its title', function () {
    searchPublishedArticleIn('noticia', ['title' => 'Título do artigo', 'excerpt' => 'Resumo falando do cronograma interno']);
    Document::factory()->create(['title' => 'Título do documento', 'description' => 'Descrição com o cronograma interno']);
    Event::factory()->create(['title' => 'Título do evento', 'description' => 'Programação do cronograma interno']);
    Training::factory()->create(['title' => 'Título do curso', 'description' => 'Ementa do cronograma interno']);
    ForumTopic::factory()->create(['title' => 'Título do tópico', 'body' => 'Mensagem sobre o cronograma interno']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'cronograma interno']));

    $response->assertSee('Título do artigo')
        ->assertSee('Título do documento')
        ->assertSee('Título do evento')
        ->assertSee('Título do curso')
        ->assertSee('Título do tópico');
});

test('does not show a group that has no result', function () {
    Document::factory()->create(['title' => 'Cartilha de acessibilidade']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'acessibilidade']));

    $response->assertSee('Ver tudo em Documentos');
    collect(['Mural', 'Notícias', 'SOS DPEMT', 'Eventos', 'Capacitações', 'Fórum'])
        ->each(fn (string $label) => $response->assertDontSee('Ver tudo em '.$label));
});

test('lists at most 5 results per group, the most recent first', function () {
    foreach (range(1, 7) as $number) {
        Document::factory()->create(['title' => "Relatório mensal {$number}", 'created_at' => now()->subMinutes($number)]);
    }

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'relatório mensal']));

    $response->assertSeeInOrder(['Relatório mensal 1', 'Relatório mensal 2', 'Relatório mensal 3', 'Relatório mensal 4', 'Relatório mensal 5'])
        ->assertDontSee('Relatório mensal 6')
        ->assertDontSee('Relatório mensal 7');
});

test('takes the characters % _ ! and \ of the term literally instead of as wildcards', function (string $term, string $matching, string $other) {
    Document::factory()->create(['title' => $matching]);
    Document::factory()->create(['title' => $other]);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => $term]));

    $response->assertSee($matching)
        ->assertDontSee($other);
})->with('search terms taken literally');

test('shows a friendly message when nothing matches the term', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'xyzinexistente']));

    $response->assertOk()
        ->assertSee('Nenhum resultado encontrado para')
        ->assertSee('xyzinexistente');
});

test('escapes the typed term so that HTML is never rendered', function () {
    $term = '<script>alert("busca")</script>';

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => $term]));

    $response->assertOk()
        ->assertDontSee($term, false)
        ->assertSee('&lt;script&gt;alert(', false);
});

test('trims and collapses the spaces of the term before searching', function () {
    Document::factory()->create(['title' => 'Planejamento estratégico 2027']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => '   Planejamento    estratégico  ']));

    $response->assertSee('Planejamento estratégico 2027');
});

test('cuts the term at 100 characters', function () {
    Document::factory()->create(['title' => 'Documento '.str_repeat('a', 100)]);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => str_repeat('a', 100).'zzz']));

    $response->assertSee('Documento '.str_repeat('a', 100));
});

test('does not break when the q parameter is not text', function () {
    $response = $this->actingAs(User::factory()->create())->get('/busca?q[]=documento');

    $response->assertOk()
        ->assertSee('Digite pelo menos 2 caracteres');
});

test('does not break when the q parameter is not valid UTF-8', function () {
    $response = $this->actingAs(User::factory()->create())->get('/busca?q=%FF%FEabc');

    $response->assertOk()
        ->assertSee('Nenhum resultado encontrado');
});

test('runs the same number of queries however many results match', function () {
    $this->actingAs(User::factory()->create());
    searchSeedEveryModule('orçamento', 1);
    $this->get(route('search', ['q' => 'orçamento']));

    $withOneResultPerGroup = searchPageQueryCount('orçamento');
    searchSeedEveryModule('orçamento', 4);
    $withFiveResultsPerGroup = searchPageQueryCount('orçamento');

    expect($withFiveResultsPerGroup)->toBe($withOneResultPerGroup);
});

test('shows "Usuário removido" as the author of a forum topic whose author was deleted', function () {
    $author = User::factory()->create(['name' => 'Maria Autora']);
    ForumTopic::factory()->create(['author_id' => $author->id, 'title' => 'Tópico de quem saiu']);
    $author->delete();

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'quem saiu']));

    $response->assertOk()
        ->assertSee('Tópico de quem saiu')
        ->assertSee('Usuário removido')
        ->assertDontSee('Maria Autora');
});

test('writes the result dates in Portuguese even when the app locale is not Portuguese', function () {
    app()->setLocale('en');
    $this->travelTo('2026-06-01 10:00:00');
    searchPublishedArticleIn('mural', ['title' => 'Aviso do recesso', 'published_at' => '2026-03-14 09:00:00']);

    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'recesso']));

    $response->assertSee('14 de março de 2026')
        ->assertDontSee('March');
});

test('titles the page "Busca" in the browser tab', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('search', ['q' => 'documento']));

    $response->assertSee('<title>Busca — Intranet DPEMT</title>', false);
});

test('searches again as the term typed on the page changes', function () {
    Document::factory()->create(['title' => 'Edital de remoção']);
    Event::factory()->create(['title' => 'Posse da nova diretoria']);

    Livewire::actingAs(User::factory()->create())->test(SearchIndex::class)
        ->assertSee('Digite pelo menos 2 caracteres')
        ->set('q', 'edital')
        ->assertSee('Edital de remoção')
        ->assertDontSee('Posse da nova diretoria')
        ->set('q', 'posse')
        ->assertSee('Posse da nova diretoria')
        ->assertDontSee('Edital de remoção');
});

test('the site header search form sends the term to the search page', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('inicio'));

    $response->assertSeeHtml('action="'.route('search').'"')
        ->assertSeeHtml('role="search"')
        ->assertSeeHtml('type="search"')
        ->assertSeeHtml('name="q"')
        ->assertSeeHtml('minlength="2"')
        ->assertSeeHtml('maxlength="100"')
        ->assertSeeHtml('aria-label="Buscar na intranet"')
        ->assertSeeHtml('aria-label="Buscar"');
});

test('the header search field is filled with the term only on the search page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('search', ['q' => 'cronograma']))
        ->assertSeeHtml('value="cronograma"');
    $this->actingAs($user)->get(route('inicio', ['q' => 'cronograma']))
        ->assertDontSeeHtml('value="cronograma"');
});
