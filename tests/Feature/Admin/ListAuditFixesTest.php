<?php

use App\Livewire\Admin\Articles\ArticleIndex;
use App\Livewire\Admin\Council\CouncilProcessIndex;
use App\Livewire\Admin\Documents\DocumentIndex;
use App\Livewire\Admin\Photos\PhotoAlbumIndex;
use App\Livewire\Admin\Roles\RoleIndex;
use App\Livewire\Admin\Trainings\TrainingIndex;
use App\Livewire\Site\Council\CouncilIndex;
use App\Models\Article;
use App\Models\CouncilProcess;
use App\Models\PhotoAlbum;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * Correções de auditoria nas telas de lista: ícone de pasta restrito a
 * classes seguras, exclusão de papel que conta usuários excluídos, ordenação
 * com desempate (paginação estável) e anos do arquivo agrupados no banco.
 */

test('o ícone da pasta aceita só letras minúsculas, números e hífen', function (string $component, string $permissionRole) {
    actingAsRole($permissionRole);

    Livewire::test($component)
        ->set('categoryName', 'Pasta nova')
        ->set('categoryColor', '#2563EB')
        ->set('categoryIcon', 'folder" onclick="alert(1)')
        ->call('saveCategory')
        ->assertHasErrors(['categoryIcon']);

    Livewire::test($component)
        ->set('categoryName', 'Pasta nova')
        ->set('categoryColor', '#2563EB')
        ->set('categoryIcon', 'scale-balanced')
        ->call('saveCategory')
        ->assertHasNoErrors();
})->with([
    'documentos' => [DocumentIndex::class, 'Administrador'],
    'capacitações' => [TrainingIndex::class, 'Administrador'],
]);

test('não exclui um papel atribuído só a usuários excluídos (soft delete)', function () {
    actingAsRole('Super Administrador');
    $role = Role::create(['name' => 'Papel antigo', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->delete();

    Livewire::test(RoleIndex::class)
        ->call('deleteRole', $role->id)
        ->assertHasErrors(['delete']);

    expect(Role::find($role->id))->not->toBeNull()
        ->and(DB::table('model_has_roles')->where('role_id', $role->id)->count())->toBe(1);
});

test('exclui um papel sem nenhum usuário, ativo ou excluído', function () {
    actingAsRole('Super Administrador');
    $role = Role::create(['name' => 'Papel vazio', 'guard_name' => 'web']);

    Livewire::test(RoleIndex::class)->call('deleteRole', $role->id)->assertHasNoErrors();

    expect(Role::find($role->id))->toBeNull();
});

test('os álbuns do admin com a mesma data ficam em ordem estável (id decrescente)', function () {
    actingAsRole('Administrador');
    $albums = PhotoAlbum::factory()->count(4)->create(['event_date' => '2026-05-01']);

    $ids = Livewire::test(PhotoAlbumIndex::class)->get('albums')->pluck('id')->all();

    expect($ids)->toBe($albums->pluck('id')->sortDesc()->values()->all());
});

test('os artigos do admin com a mesma data de publicação ficam em ordem estável (id decrescente)', function () {
    actingAsRole('Administrador');
    $articles = Article::factory()->count(4)->create(['is_published' => true, 'published_at' => '2026-05-01 10:00:00']);

    $ids = Livewire::test(ArticleIndex::class)->get('articles')->pluck('id')->all();

    expect($ids)->toBe($articles->pluck('id')->sortDesc()->values()->all());
});

test('os processos do Conselho com o mesmo número SEI ficam em ordem estável (id decrescente)', function () {
    actingAsRole('Super Administrador');
    $processes = CouncilProcess::factory()->count(4)->create(['sei_number' => '0001/2026', 'is_published' => true]);
    $expected = $processes->pluck('id')->sortDesc()->values()->all();

    expect(Livewire::test(CouncilProcessIndex::class)->get('processes')->pluck('id')->all())->toBe($expected)
        ->and(Livewire::test(CouncilIndex::class)->get('processes')->pluck('id')->all())->toBe($expected);
});

test('os anos do arquivo de Notícias vêm de uma consulta agrupada, não de todos os artigos', function () {
    actingAsRole('Administrador');
    Article::factory()->count(2)->create(['published_at' => '2026-03-10 10:00:00']);
    Article::factory()->create(['published_at' => '2024-01-05 10:00:00']);
    Article::factory()->create(['published_at' => null]);

    DB::enableQueryLog();
    $years = Livewire::test(ArticleIndex::class)->viewData('archiveYears');
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($years->all())->toBe([2026 => 2, 2024 => 1])
        ->and($queries->contains(fn (string $sql) => str_contains($sql, 'strftime') && str_contains($sql, 'group by')))->toBeTrue();
});
