<?php

use App\Livewire\Admin\ActivityLogIndex;
use App\Livewire\Admin\Articles\ArticleIndex;
use App\Livewire\Admin\Council\CouncilProcessIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Documents\DocumentIndex;
use App\Livewire\Admin\Forum\AdminForumIndex;
use App\Livewire\Admin\Photos\PhotoAlbumIndex;
use App\Livewire\Admin\Trainings\TrainingIndex;
use App\Livewire\Admin\Users\UserIndex;
use App\Livewire\Admin\Videos\VideoIndex;
use App\Livewire\Site\Council\CouncilIndex;
use App\Livewire\Site\Documents\DocumentsIndex;
use App\Livewire\Site\Forum\ForumIndex;
use App\Livewire\Site\Mural\ArticlesByTag;
use App\Livewire\Site\Mural\MuralIndex;
use App\Livewire\Site\Noticias\NoticiasIndex;
use App\Livewire\Site\Sos\SosIndex;
use App\Livewire\Site\Trainings\TrainingsIndex;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Category;
use App\Models\CouncilProcess;
use App\Models\Document;
use App\Models\ForumTopic;
use App\Models\PhotoAlbum;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use App\Models\Video;
use Livewire\Livewire;

/*
 * O ClampsPaginationTest usa componentes falsos; aqui o mesmo cenário roda nas telas
 * REAIS que usam o trait: com a lista na última página (a 2ª), some o único item dela
 * (excluído por outra pessoa ou pela própria tela) e o componente tem de voltar para a
 * página anterior em vez de mostrar uma página fantasma vazia.
 *
 * Cada caso cria (por página + 1) registros "Registro 00", "Registro 01"..., abre a
 * página 2, apaga o último registro direto no banco e re-renderiza. Fora do dataset:
 * MediaLibraryIndex (paginação em memória, com teste próprio no MediaLibraryTest).
 * As telas que excluem por ação (artigos, documentos, usuários...) também têm o teste
 * "goes back to the last page..." no próprio arquivo de gerenciamento.
 */

/** Rótulo do registro i, único e estável ("Registro 03"). */
function clampedLabel(int $i): string
{
    return 'Registro '.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
}

/** Cria a categoria informada e devolve um criador de artigos publicados nela. */
function publishedArticlesIn(string $slug, string $name): Closure
{
    $category = Category::factory()->create(['name' => $name, 'slug' => $slug]);

    return fn (int $i) => Article::factory()->hasAttached($category)->create([
        'title' => clampedLabel($i),
        'is_published' => true,
        'published_at' => now()->subMinutes($i),
    ]);
}

dataset('real paginated components', function () {
    return [
        'admin articles' => [[
            'component' => ArticleIndex::class, 'role' => 'Administrador', 'perPage' => 6,
            'make' => fn (int $i) => Article::factory()->create(['title' => clampedLabel($i), 'is_published' => true, 'published_at' => now()->subMinutes($i)]),
        ]],
        'admin dashboard recent articles' => [[
            'component' => Dashboard::class, 'role' => 'Administrador', 'perPage' => 5, 'pageName' => 'articlesPage',
            'make' => fn (int $i) => Article::factory()->create(['title' => clampedLabel($i), 'is_published' => true, 'published_at' => now()->subMinutes($i)]),
        ]],
        'admin council processes' => [[
            'component' => CouncilProcessIndex::class, 'role' => 'Defensor', 'perPage' => 10,
            'make' => fn (int $i) => CouncilProcess::factory()->create(['sei_number' => sprintf('2025.0.%09d-0', 1000 - $i), 'subject' => clampedLabel($i)]),
        ]],
        'admin documents' => [[
            'component' => DocumentIndex::class, 'role' => 'Administrador', 'perPage' => 10,
            'make' => fn (int $i) => Document::factory()->create(['title' => clampedLabel($i), 'created_at' => now()->subMinutes($i)]),
        ]],
        'admin forum topics' => [[
            'component' => AdminForumIndex::class, 'role' => 'Administrador', 'perPage' => 10,
            'make' => fn (int $i) => ForumTopic::factory()->create(['title' => clampedLabel($i), 'created_at' => now()->subMinutes($i)]),
        ]],
        'admin photo albums' => [[
            'component' => PhotoAlbumIndex::class, 'role' => 'Administrador', 'perPage' => 10,
            'make' => fn (int $i) => PhotoAlbum::factory()->create(['title' => clampedLabel($i), 'event_date' => now()->subDays($i)->toDateString()]),
        ]],
        'admin trainings' => [[
            'component' => TrainingIndex::class, 'role' => 'Administrador', 'perPage' => 10,
            'make' => fn (int $i) => Training::factory()->create(['title' => clampedLabel($i), 'created_at' => now()->subMinutes($i)]),
        ]],
        'admin users' => [[
            'component' => UserIndex::class, 'role' => 'Super Administrador', 'perPage' => 10,
            // Filtra pelo prefixo: a conta logada também é um usuário e entraria na contagem.
            'prepare' => fn ($component) => $component->set('search', 'Registro'),
            'make' => fn (int $i) => User::factory()->create(['name' => clampedLabel($i)]),
        ]],
        'admin videos' => [[
            'component' => VideoIndex::class, 'role' => 'Administrador', 'perPage' => 10,
            'make' => fn (int $i) => Video::factory()->create(['title' => clampedLabel($i), 'created_at' => now()->subMinutes($i)]),
        ]],
        'admin activity log' => [[
            'component' => ActivityLogIndex::class, 'role' => 'Super Administrador', 'perPage' => 10,
            'make' => fn (int $i) => tap(
                ActivityLog::create(['action' => 'created', 'description' => clampedLabel($i), 'user_id' => auth()->id()]),
                fn (ActivityLog $log) => $log->forceFill(['created_at' => now()->subMinutes($i)])->saveQuietly(),
            ),
        ]],
        'site council processes' => [[
            'component' => CouncilIndex::class, 'role' => null, 'perPage' => 10,
            'make' => fn (int $i) => CouncilProcess::factory()->create(['sei_number' => sprintf('2025.0.%09d-0', 1000 - $i), 'subject' => clampedLabel($i)]),
        ]],
        'site documents' => [[
            'component' => DocumentsIndex::class, 'role' => null, 'perPage' => 10,
            'make' => fn (int $i) => Document::factory()->create(['title' => clampedLabel($i), 'is_published' => true, 'created_at' => now()->subMinutes($i)]),
        ]],
        'site forum topics' => [[
            'component' => ForumIndex::class, 'role' => null, 'perPage' => 10,
            'make' => fn (int $i) => ForumTopic::factory()->create(['title' => clampedLabel($i), 'created_at' => now()->subMinutes($i)]),
        ]],
        'site mural articles by tag' => [[
            'component' => ArticlesByTag::class, 'params' => ['tag' => 'Registros'], 'role' => null, 'perPage' => 8,
            'setup' => fn () => publishedArticlesIn('registros', 'Registros'),
        ]],
        'site mural' => [[
            'component' => MuralIndex::class, 'role' => null, 'perPage' => 9,
            'setup' => fn () => publishedArticlesIn('mural', 'Mural'),
        ]],
        'site news' => [[
            'component' => NoticiasIndex::class, 'role' => null, 'perPage' => 6,
            'setup' => fn () => publishedArticlesIn('noticia', 'Notícia'),
        ]],
        'site sos' => [[
            'component' => SosIndex::class, 'role' => null, 'perPage' => 9,
            'setup' => fn () => publishedArticlesIn('sos-dpemt', 'SOS DPEMT'),
        ]],
        'site trainings' => [[
            'component' => TrainingsIndex::class, 'role' => null, 'perPage' => 10,
            'setup' => function (): Closure {
                $category = TrainingCategory::factory()->create();

                return fn (int $i) => Training::factory()->create(['title' => clampedLabel($i), 'is_published' => true, 'training_category_id' => $category->id, 'created_at' => now()->subMinutes($i)]);
            },
            'prepare' => fn ($component) => $component->call('selectCategory', TrainingCategory::value('id')),
        ]],
    ];
});

test('a real list goes back to the previous page when the only item of its last page disappears', function (array $case) {
    if ($case['role'] !== null) {
        actingAsRole($case['role']);
    } else {
        $this->actingAs(User::factory()->create());
    }

    $make = isset($case['setup']) ? ($case['setup'])() : $case['make'];
    $perPage = $case['perPage'];
    $pageName = $case['pageName'] ?? 'page';
    $pageKey = 'paginators.'.$pageName;

    $records = collect(range(0, $perPage))->map(fn (int $i) => $make($i));

    $component = Livewire::test($case['component'], $case['params'] ?? []);

    if (isset($case['prepare'])) {
        ($case['prepare'])($component);
    }

    $component->call('gotoPage', 2, $pageName)
        ->assertSet($pageKey, 2)
        ->assertSee(clampedLabel($perPage));

    // Sai o único item da última página, direto no banco (como outra pessoa excluindo).
    $records->last()->delete();

    $component->call('$refresh')->assertSet($pageKey, 1);

    foreach (range(0, $perPage - 1) as $i) {
        $component->assertSee(clampedLabel($i));
    }

    $component->assertDontSee(clampedLabel($perPage));
})->with('real paginated components');
