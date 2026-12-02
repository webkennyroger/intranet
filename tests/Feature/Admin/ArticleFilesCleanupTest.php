<?php

use App\Livewire\Admin\Articles\ArticleForm;
use App\Livewire\Admin\Articles\ArticleIndex;
use App\Models\Article;
use App\Models\Comment;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Excluir ou editar um artigo não pode deixar arquivo órfão no disco, curtida
 * nem comentário para trás, e também não pode apagar um arquivo que outro
 * registro ainda usa (o mesmo caminho é compartilhado entre módulos).
 */

/**
 * Os quatro arquivos próprios de um artigo: imagem em destaque, anexo e imagem
 * de campos personalizados e uma imagem dentro do corpo. O nome deixa cada
 * artigo do teste com os seus.
 *
 * @return array{cover: string, manual: string, chart: string, bodyPhoto: string}
 */
function articleFilePaths(string $name): array
{
    return [
        'cover' => "articles/{$name}-capa.jpg",
        'manual' => "articles/custom/{$name}-manual.pdf",
        'chart' => "articles/custom/{$name}-grafico.png",
        'bodyPhoto' => "articles/body/{$name}-foto.jpg",
    ];
}

/**
 * Grava arquivos de mentira no disco "public" (falso), como se já tivessem
 * sido enviados.
 *
 * @param  array<int|string, string>  $paths
 */
function putArticleFilesOnPublicDisk(array $paths): void
{
    foreach ($paths as $path) {
        Storage::disk('public')->put($path, 'conteúdo de '.$path);
    }
}

/**
 * Artigo que usa os quatro arquivos de articleFilePaths(), já gravados no disco.
 */
function articleWithFiles(string $name): Article
{
    $files = articleFilePaths($name);
    putArticleFilesOnPublicDisk($files);

    return Article::factory()->create([
        'featured_image' => $files['cover'],
        'body' => '<p>Texto</p><img src="/storage/'.$files['bodyPhoto'].'">',
        'custom_fields' => [
            ['type' => 'arquivo', 'label' => 'Manual', 'value' => $files['manual']],
            ['type' => 'imagem', 'label' => 'Gráfico', 'value' => $files['chart']],
            ['type' => 'texto', 'label' => 'Prazo', 'value' => '10 dias'],
            ['type' => 'link', 'label' => 'Edital', 'value' => 'https://exemplo.gov.br/edital.pdf'],
        ],
    ]);
}

test('deleting an article deletes its featured image, attachments and body images from the disk', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleWithFiles('a');

    Livewire::test(ArticleIndex::class)->call('delete', $article->id);

    expect(Article::find($article->id))->toBeNull();
    foreach (articleFilePaths('a') as $path) {
        Storage::disk('public')->assertMissing($path);
    }
});

test('deleting an article keeps the files that another record still uses', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleWithFiles('a');
    $files = articleFilePaths('a');
    Article::factory()->create(['featured_image' => $files['cover'], 'body' => '<img src="/storage/'.$files['bodyPhoto'].'">']);
    Document::factory()->create(['file_path' => $files['manual']]);

    Livewire::test(ArticleIndex::class)->call('delete', $article->id);

    Storage::disk('public')->assertExists($files['cover']);
    Storage::disk('public')->assertExists($files['manual']);
    Storage::disk('public')->assertExists($files['bodyPhoto']);
    Storage::disk('public')->assertMissing($files['chart']);
});

test('deleting an article deletes its likes and comments but leaves the other articles alone', function () {
    actingAsRole('Administrador');
    $article = Article::factory()->create();
    $other = Article::factory()->create();
    $fans = User::factory()->count(2)->create();
    $formerFan = User::factory()->create();
    $article->likedByUsers()->attach([...$fans->modelKeys(), $formerFan->id]);
    $other->likedByUsers()->attach($fans);
    $formerFan->delete();
    $comment = Comment::factory()->create(['article_id' => $article->id]);
    Comment::factory()->create(['article_id' => $article->id, 'parent_id' => $comment->id]);
    $keptComment = Comment::factory()->create(['article_id' => $other->id]);

    Livewire::test(ArticleIndex::class)->call('delete', $article->id);

    expect(DB::table('likes')->where('likeable_type', 'article')->where('likeable_id', $article->id)->count())->toBe(0)
        ->and(DB::table('likes')->where('likeable_type', 'article')->where('likeable_id', $other->id)->count())->toBe(2)
        ->and(Comment::where('article_id', $article->id)->count())->toBe(0)
        ->and(Comment::pluck('id')->all())->toBe([$keptComment->id]);
});

test('bulk deleting articles cleans up the files, likes and comments of every selected article', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $first = articleWithFiles('a');
    $second = articleWithFiles('b');
    $untouched = articleWithFiles('c');
    $fan = User::factory()->create();
    foreach ([$first, $second, $untouched] as $article) {
        $article->likedByUsers()->attach($fan);
        Comment::factory()->create(['article_id' => $article->id]);
    }

    Livewire::test(ArticleIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete');

    foreach (['a', 'b'] as $name) {
        foreach (articleFilePaths($name) as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }
    foreach (articleFilePaths('c') as $path) {
        Storage::disk('public')->assertExists($path);
    }
    expect(DB::table('likes')->where('likeable_type', 'article')->pluck('likeable_id')->all())->toBe([$untouched->id])
        ->and(Comment::pluck('article_id')->all())->toBe([$untouched->id]);
});

test('replacing the featured image deletes the old file and keeps the new one', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/antiga.jpg']);
    $article = Article::factory()->create(['featured_image' => 'articles/antiga.jpg']);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('featuredImage', UploadedFile::fake()->image('nova.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $article->refresh();
    expect($article->featured_image)->not->toBe('articles/antiga.jpg');
    Storage::disk('public')->assertExists($article->featured_image);
    Storage::disk('public')->assertMissing('articles/antiga.jpg');
});

test('removing the featured image deletes its file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/antiga.jpg']);
    $article = Article::factory()->create(['featured_image' => 'articles/antiga.jpg']);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->call('removeFeaturedImage')
        ->call('save')
        ->assertHasNoErrors();

    expect($article->refresh()->featured_image)->toBeNull();
    Storage::disk('public')->assertMissing('articles/antiga.jpg');
});

test('replacing the featured image keeps the old file while another article still uses it', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/compartilhada.jpg']);
    $article = Article::factory()->create(['featured_image' => 'articles/compartilhada.jpg']);
    Article::factory()->create(['featured_image' => 'articles/compartilhada.jpg']);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->call('removeFeaturedImage')
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists('articles/compartilhada.jpg');
});

test('saving an article without touching its files keeps all of them', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleWithFiles('a');

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('title', 'Título novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($article->refresh()->title)->toBe('Título novo');
    foreach (articleFilePaths('a') as $path) {
        Storage::disk('public')->assertExists($path);
    }
});

test('replacing an attachment deletes the old file and removing a file field deletes its file', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = articleWithFiles('a');
    $files = articleFilePaths('a');

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('customFields.0.file', UploadedFile::fake()->create('manual-novo.pdf', 50))
        ->call('removeCustomField', 1)
        ->call('save')
        ->assertHasNoErrors();

    $attachments = collect($article->refresh()->custom_fields)->whereIn('type', ['arquivo', 'imagem']);
    expect($attachments)->toHaveCount(1)
        ->and($attachments->first()['value'])->not->toBe($files['manual']);
    Storage::disk('public')->assertExists($attachments->first()['value']);
    Storage::disk('public')->assertMissing($files['manual']);
    Storage::disk('public')->assertMissing($files['chart']);
    Storage::disk('public')->assertExists($files['cover']);
});

test('a body image removed from the text is deleted, while the ones that stay or that another article uses are kept', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/body/fica.jpg', 'articles/body/sai.jpg', 'articles/body/outro.jpg']);
    Article::factory()->create(['body' => '<img src="/storage/articles/body/outro.jpg">']);
    $article = Article::factory()->create([
        'body' => '<p>x</p><img src="/storage/articles/body/fica.jpg"><img src="/storage/articles/body/sai.jpg"><img src="/storage/articles/body/outro.jpg">',
    ]);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('body', '<p>x</p><img src="/storage/articles/body/fica.jpg">')
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists('articles/body/fica.jpg');
    Storage::disk('public')->assertMissing('articles/body/sai.jpg');
    Storage::disk('public')->assertExists('articles/body/outro.jpg');
});

test('removing an attachment keeps its file while another article still has it as an attachment', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/custom/compartilhado.pdf']);
    $customFields = [['type' => 'arquivo', 'label' => 'Manual', 'value' => 'articles/custom/compartilhado.pdf']];
    $article = Article::factory()->create(['custom_fields' => $customFields]);
    Article::factory()->create(['custom_fields' => $customFields]);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->call('removeCustomField', 0)
        ->call('save')
        ->assertHasNoErrors();

    expect($article->refresh()->custom_fields)->toBe([]);
    Storage::disk('public')->assertExists('articles/custom/compartilhado.pdf');
});

test('what the client sends in existingPath never decides which file is deleted', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    putArticleFilesOnPublicDisk(['articles/custom/manual.pdf', 'articles/custom/solto.pdf']);
    $article = Article::factory()->create([
        'custom_fields' => [['type' => 'arquivo', 'label' => 'Manual', 'value' => 'articles/custom/manual.pdf']],
    ]);

    Livewire::test(ArticleForm::class, ['article' => $article])
        ->set('customFields.0.existingPath', 'articles/custom/solto.pdf')
        ->call('removeCustomField', 0)
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing('articles/custom/manual.pdf');
    Storage::disk('public')->assertExists('articles/custom/solto.pdf');
});

test('applying twice keeps the files that the first apply saved', function () {
    Storage::fake('public');
    actingAsRole('Administrador');
    $article = Article::factory()->create();

    $component = Livewire::test(ArticleForm::class, ['article' => $article])
        ->call('addCustomField')
        ->set('customFields.0.type', 'arquivo')
        ->set('customFields.0.label', 'Manual')
        ->set('customFields.0.file', UploadedFile::fake()->create('manual.pdf', 50))
        ->set('featuredImage', UploadedFile::fake()->image('capa.jpg'))
        ->call('apply')
        ->assertHasNoErrors();
    $cover = $article->refresh()->featured_image;
    $manual = $article->custom_fields[0]['value'];

    $component->set('title', 'Segundo apply')->call('apply')->assertHasNoErrors();

    $article->refresh();
    expect($article->title)->toBe('Segundo apply')
        ->and($article->featured_image)->toBe($cover)
        ->and($article->custom_fields[0]['value'])->toBe($manual);
    Storage::disk('public')->assertExists($cover);
    Storage::disk('public')->assertExists($manual);
});
