<?php

use App\Models\CouncilProcess;
use App\Models\DocumentCategory;
use App\Models\EventCategory;
use App\Models\TrainingCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Database\Seeders\CouncilProcessSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\DocumentCategorySeeder;
use Database\Seeders\EventCategorySeeder;
use Database\Seeders\HomeContentSeeder;
use Database\Seeders\TrainingCategorySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quantidade de linhas de cada tabela do aplicativo (fora as de infraestrutura do
 * framework), para provar que rodar um seeder de novo não duplica nada.
 *
 * @return array<string, int>
 */
function seededTableCounts(): array
{
    return collect(Schema::getTableListing(schemaQualified: false))
        ->reject(fn (string $table) => in_array($table, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'], true))
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
        ->sort()
        ->all();
}

test('the DatabaseSeeder runs without errors and fills the essential tables', function () {
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('roles')->count())->toBe(3)
        ->and(DB::table('permissions')->count())->toBeGreaterThan(0)
        ->and(DocumentCategory::count())->toBeGreaterThan(0)
        ->and(TrainingCategory::count())->toBeGreaterThan(0)
        ->and(EventCategory::count())->toBeGreaterThan(0)
        ->and(CouncilProcess::count())->toBeGreaterThan(0);

    // O usuário padrão do primeiro acesso: Super Administrador (conta escopada, sem contar os do DemoContent).
    $admin = User::where('email', 'admin@defensoria.am.gov.br')->sole();
    expect($admin->hasRole('Super Administrador'))->toBeTrue();
});

test('the DatabaseSeeder is idempotent: a second run duplicates no role, permission, category or process', function () {
    $this->seed(DatabaseSeeder::class);
    $first = seededTableCounts();

    $this->seed(DatabaseSeeder::class);

    expect(seededTableCounts())->toBe($first);
    expect(User::where('email', 'admin@defensoria.am.gov.br')->count())->toBe(1)
        ->and(DB::table('roles')->count())->toBe(3);
});

test('each seeder runs on its own and a second run changes nothing', function (string $seeder) {
    $empty = seededTableCounts();
    $this->seed(AclSeeder::class);
    $this->seed($seeder);
    $first = seededTableCounts();

    // Não passa "vazio": o seeder gravou alguma coisa na primeira rodada.
    expect(array_sum($first))->toBeGreaterThan(array_sum($empty));

    $this->seed($seeder);

    expect(seededTableCounts())->toBe($first);
})->with([
    'AclSeeder' => AclSeeder::class,
    'DocumentCategorySeeder' => DocumentCategorySeeder::class,
    'EventCategorySeeder' => EventCategorySeeder::class,
    'TrainingCategorySeeder' => TrainingCategorySeeder::class,
    'CouncilProcessSeeder' => CouncilProcessSeeder::class,
    'HomeContentSeeder' => HomeContentSeeder::class,
    'DemoContentSeeder' => DemoContentSeeder::class,
]);

test('the category seeders create their standard folders', function () {
    $this->seed(DocumentCategorySeeder::class);
    $this->seed(TrainingCategorySeeder::class);
    $this->seed(EventCategorySeeder::class);

    expect(DocumentCategory::pluck('slug')->all())->toContain('resolucoes', 'contratos')
        ->and(TrainingCategory::pluck('slug')->all())->toContain('treinamento', 'curso')
        ->and(EventCategory::pluck('name')->all())->toContain('Reunião');
});

test('the CouncilProcessSeeder publishes the real SEI processes', function () {
    $this->seed(CouncilProcessSeeder::class);

    expect(CouncilProcess::where('is_published', false)->count())->toBe(0)
        ->and(CouncilProcess::where('sei_number', '2025.0.000019186-8')->count())->toBe(1);
});
