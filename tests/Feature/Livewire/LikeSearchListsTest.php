<?php

use App\Livewire\Admin\Articles\ArticleIndex;
use App\Livewire\Admin\Documents\DocumentIndex;
use App\Livewire\Admin\Forum\AdminForumIndex;
use App\Livewire\Admin\Photos\PhotoAlbumIndex;
use App\Livewire\Admin\Trainings\TrainingIndex;
use App\Livewire\Admin\Videos\VideoIndex;
use App\Livewire\Site\Documents\DocumentsIndex;
use App\Livewire\Site\Mural\MuralIndex;
use App\Livewire\Site\Noticias\NoticiasIndex;
use App\Livewire\Site\Sos\SosIndex;
use App\Livewire\Site\Trainings\TrainingsIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\Document;
use App\Models\ForumTopic;
use App\Models\PhotoAlbum;
use App\Models\Training;
use App\Models\Video;
use Livewire\Livewire;

/*
 * Buscas das listas (admin e site): `%` e `_` digitados no campo valem como
 * texto puro, e não como curingas do LIKE que casam com tudo.
 */

/**
 * Cria três registros ("100% certo", "arquivo_final" e "Plano comum") com o
 * criador informado e confere o que cada termo de busca devolve na lista.
 *
 * @param  callable(string): mixed  $make
 */
function assertSearchIsLiteral(string $component, string $computed, callable $make): void
{
    $make('Plano comum');
    $make('100% certo');
    $make('arquivo_final');

    $titles = fn (string $term): array => Livewire::test($component)
        ->set('search', $term)
        ->get($computed)
        ->pluck('title')
        ->all();

    expect($titles('_'))->toBe(['arquivo_final'])
        ->and($titles('%'))->toBe(['100% certo'])
        ->and($titles('final'))->toBe(['arquivo_final'])
        ->and($titles('plano'))->toBe(['Plano comum']);
}

/**
 * Artigo publicado na categoria de sistema informada.
 */
function searchableArticle(string $slug, string $title): Article
{
    $category = Category::firstOrCreate(['slug' => $slug], ['name' => $slug]);

    return Article::factory()->hasAttached($category)->create([
        'title' => $title,
        'is_published' => true,
        'published_at' => now()->subMinute(),
    ]);
}

test('a busca do admin de Notícias trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(ArticleIndex::class, 'articles', fn (string $title) => Article::factory()->create(['title' => $title, 'excerpt' => 'Resumo']));
});

test('a busca do admin de Documentos trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(DocumentIndex::class, 'documents', fn (string $title) => Document::factory()->create(['title' => $title]));
});

test('a busca do admin do Fórum trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(AdminForumIndex::class, 'topics', fn (string $title) => ForumTopic::factory()->create(['title' => $title]));
});

test('a busca do admin de Vídeos trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(VideoIndex::class, 'videos', fn (string $title) => Video::factory()->create(['title' => $title]));
});

test('a busca do admin de Fotos trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(PhotoAlbumIndex::class, 'albums', fn (string $title) => PhotoAlbum::factory()->create(['title' => $title]));
});

test('a busca do admin de Capacitações trata % e _ como texto', function () {
    actingAsRole('Administrador');

    assertSearchIsLiteral(TrainingIndex::class, 'trainings', fn (string $title) => Training::factory()->create(['title' => $title]));
});

test('a busca de Documentos do site trata % e _ como texto', function () {
    actingAsRole('Defensor');

    assertSearchIsLiteral(DocumentsIndex::class, 'documents', fn (string $title) => Document::factory()->create(['title' => $title, 'is_published' => true]));
});

test('a busca de Capacitações do site trata % e _ como texto', function () {
    actingAsRole('Defensor');

    assertSearchIsLiteral(TrainingsIndex::class, 'trainings', fn (string $title) => Training::factory()->create(['title' => $title, 'is_published' => true]));
});

test('a busca do Mural trata % e _ como texto', function () {
    actingAsRole('Defensor');

    assertSearchIsLiteral(MuralIndex::class, 'articles', fn (string $title) => searchableArticle('mural', $title));
});

test('a busca de Notícias do site trata % e _ como texto', function () {
    actingAsRole('Defensor');

    assertSearchIsLiteral(NoticiasIndex::class, 'articles', fn (string $title) => searchableArticle('noticia', $title));
});

test('a busca do SOS DPEMT trata % e _ como texto', function () {
    actingAsRole('Defensor');

    assertSearchIsLiteral(SosIndex::class, 'articles', fn (string $title) => searchableArticle('sos-dpemt', $title));
});
