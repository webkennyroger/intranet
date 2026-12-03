<?php

use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\BirthdayBanner;
use App\Models\Category;
use App\Models\CouncilProcess;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\ForumTopic;
use App\Models\PhotoAlbum;
use App\Models\ServiceLink;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use App\Models\Video;
use Carbon\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

// Um teste troca o idioma do Carbon para provar que a tela não depende dele.
afterEach(fn () => Carbon::setLocale('pt_BR'));

test('a Super Administrador can view the activity log page', function () {
    actingAsRole('Super Administrador');

    $this->get(route('admin.activity-log.index'))->assertStatus(200);
});

test('an Administrador is forbidden from the activity log page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.activity-log.index'))->assertStatus(403);
});

test('a Defensor is forbidden from the activity log page', function () {
    actingAsRole('Defensor');

    $this->get(route('admin.activity-log.index'))->assertStatus(403);
});

test('the list shows every log entry ordered by newest first', function () {
    $admin = actingAsRole('Super Administrador');
    $article = Article::factory()->create();
    $older = ActivityLog::create(['action' => 'created', 'description' => 'Primeiro Registro', 'user_id' => $admin->id, 'subject_type' => Article::class, 'subject_id' => $article->id]);
    $older->forceFill(['created_at' => now()->subDay()])->saveQuietly();
    $newer = ActivityLog::create(['action' => 'updated', 'description' => 'Segundo Registro', 'user_id' => $admin->id, 'subject_type' => Article::class, 'subject_id' => $article->id]);
    $newer->forceFill(['created_at' => now()])->saveQuietly();

    Livewire::test(ActivityLogIndex::class)
        ->assertSeeInOrder(['Segundo Registro', 'Primeiro Registro']);
});

test('search filters by description', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Mural "Boletim" criado(a)', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Documento "Edital" criado(a)', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('search', 'Boletim')
        ->assertSee('Boletim')
        ->assertDontSee('Edital');
});

test('action filter narrows the list to a single action', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Criação aqui', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'deleted', 'description' => 'Exclusão aqui', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->call('setActionFilter', 'created')
        ->assertSee('Criação aqui')
        ->assertDontSee('Exclusão aqui');
});

test('type filter narrows the list to a single subject type', function () {
    $admin = actingAsRole('Super Administrador');
    $article = Article::factory()->create();
    ActivityLog::create(['action' => 'created', 'description' => 'No mural', 'user_id' => $admin->id, 'subject_type' => Article::class, 'subject_id' => $article->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'No usuario', 'user_id' => $admin->id, 'subject_type' => User::class, 'subject_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('typeFilter', Article::class)
        ->assertSee('No mural')
        ->assertDontSee('No usuario');
});

test('applying a custom date range narrows the list to that interval', function () {
    $admin = actingAsRole('Super Administrador');
    $inside = ActivityLog::create(['action' => 'created', 'description' => 'Dentro do intervalo', 'user_id' => $admin->id]);
    $inside->forceFill(['created_at' => '2026-05-10 12:00:00'])->saveQuietly();
    $outside = ActivityLog::create(['action' => 'created', 'description' => 'Fora do intervalo', 'user_id' => $admin->id]);
    $outside->forceFill(['created_at' => '2026-01-01 12:00:00'])->saveQuietly();

    Livewire::test(ActivityLogIndex::class)
        ->set('dateFrom', '2026-05-01')
        ->set('dateTo', '2026-05-31')
        ->call('applyDateRange')
        ->assertSee('Dentro do intervalo')
        ->assertDontSee('Fora do intervalo');
});

test('applying a custom date range requires the end date on or after the start date', function () {
    actingAsRole('Super Administrador');

    Livewire::test(ActivityLogIndex::class)
        ->set('dateFrom', '2026-05-31')
        ->set('dateTo', '2026-05-01')
        ->call('applyDateRange')
        ->assertHasErrors(['dateTo']);
});

test('the date range errors name the fields in Portuguese', function () {
    actingAsRole('Super Administrador');

    Livewire::test(ActivityLogIndex::class)
        ->set('dateFrom', '2026-05-31')
        ->set('dateTo', '2026-05-01')
        ->call('applyDateRange')
        ->assertSee('O campo data final deve ser uma data posterior ou igual a data inicial.')
        ->set('dateFrom', '')
        ->call('applyDateRange')
        ->assertSee('O campo data inicial é obrigatório.');
});

test('clearing the date range removes it from the filter', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro antigo', 'user_id' => $admin->id]);
    $log->forceFill(['created_at' => '2026-01-01 12:00:00'])->saveQuietly();

    Livewire::test(ActivityLogIndex::class)
        ->set('dateFrom', '2026-05-01')
        ->set('dateTo', '2026-05-31')
        ->call('applyDateRange')
        ->assertDontSee('Registro antigo')
        ->call('clearDateRange')
        ->assertSee('Registro antigo');
});

test('opening a log detail exposes it to the view', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Detalhe aqui', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSet('selectedLogId', $log->id)
        ->assertSee('Detalhe aqui');
});

test('exporting to Excel returns a downloadable xlsx response scoped to the action filter', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Criação aqui', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'deleted', 'description' => 'Exclusão aqui', 'user_id' => $admin->id]);

    $component = app(ActivityLogIndex::class);
    $component->actionFilter = 'created';
    $response = $component->exportExcel();

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('exporting to PDF returns a downloadable pdf response', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Criação aqui', 'user_id' => $admin->id]);

    $response = app(ActivityLogIndex::class)->exportPdf();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
});

test('search treats % and _ as plain characters instead of wildcards', function () {
    $admin = actingAsRole('Super Administrador');
    ActivityLog::create(['action' => 'created', 'description' => 'Meta de 100% concluída', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Meta de 100 por cento concluída', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Arquivo plano_de_trabalho', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Arquivo plano de trabalho', 'user_id' => $admin->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Aviso urgente!', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('search', '100%')
        ->assertSee('Meta de 100% concluída')
        ->assertDontSee('Meta de 100 por cento concluída')
        ->set('search', 'plano_de')
        ->assertSee('plano_de_trabalho')
        ->assertDontSee('plano de trabalho')
        ->set('search', 'urgente!')
        ->assertSee('Aviso urgente!');
});

test('search also finds the records by the name of the user who did the action', function () {
    actingAsRole('Super Administrador');
    $author = User::factory()->create(['name' => 'Joana Editora']);
    $other = User::factory()->create(['name' => 'Pedro Revisor']);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito pela Joana', 'user_id' => $author->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito pelo Pedro', 'user_id' => $other->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('search', 'Editora')
        ->assertSee('Feito pela Joana')
        ->assertDontSee('Feito pelo Pedro');
});

test('names every subject type the history records in Portuguese', function (?string $subjectType, string $label) {
    expect(ActivityLog::make(['subject_type' => $subjectType])->subject_label)->toBe($label);
})->with([
    'Mural' => [Article::class, 'Mural'],
    'categoria' => [Category::class, 'Categoria'],
    'documento' => [Document::class, 'Documento'],
    'pasta de documentos' => [DocumentCategory::class, 'Pasta de Documentos'],
    'serviço' => [ServiceLink::class, 'Serviço'],
    'álbum' => [PhotoAlbum::class, 'Álbum de Fotos'],
    'vídeo' => [Video::class, 'Vídeo'],
    'evento' => [Event::class, 'Evento'],
    'categoria de evento' => [EventCategory::class, 'Categoria de Evento'],
    'capacitação' => [Training::class, 'Capacitação'],
    'categoria de capacitação' => [TrainingCategory::class, 'Categoria de Capacitação'],
    'usuário' => [User::class, 'Usuário'],
    'fórum' => [ForumTopic::class, 'Fórum'],
    'papel' => [Role::class, 'Papel'],
    'processo do Conselho' => [CouncilProcess::class, 'Processo do Conselho'],
    'banner de aniversário' => [BirthdayBanner::class, 'Banner de Aniversário'],
    'tipo desconhecido' => ['App\Models\Algo', 'Algo'],
    'sem tipo' => [null, 'Sistema'],
]);

test('the type filter offers the subject types that were missing from it', function (string $subjectType, string $label) {
    actingAsRole('Super Administrador');

    Livewire::test(ActivityLogIndex::class)
        ->assertSeeHtml('<option value="'.$subjectType.'">'.$label.'</option>');
})->with([
    'categoria' => [Category::class, 'Categoria'],
    'pasta de documentos' => [DocumentCategory::class, 'Pasta de Documentos'],
    'categoria de evento' => [EventCategory::class, 'Categoria de Evento'],
    'categoria de capacitação' => [TrainingCategory::class, 'Categoria de Capacitação'],
    'papel' => [Role::class, 'Papel'],
    'processo do Conselho' => [CouncilProcess::class, 'Processo do Conselho'],
    'banner de aniversário' => [BirthdayBanner::class, 'Banner de Aniversário'],
]);

test('the type filter narrows the list to the new subject types too', function () {
    $admin = actingAsRole('Super Administrador');
    $process = CouncilProcess::factory()->create();
    ActivityLog::create(['action' => 'created', 'description' => 'Processo registrado', 'user_id' => $admin->id, 'subject_type' => CouncilProcess::class, 'subject_id' => $process->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Usuário registrado', 'user_id' => $admin->id, 'subject_type' => User::class, 'subject_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('typeFilter', CouncilProcess::class)
        ->assertSee('Processo registrado')
        ->assertDontSee('Usuário registrado');
});

test('the list tells apart the actions of the system from the actions of a removed user', function () {
    actingAsRole('Super Administrador');
    $removed = User::factory()->create(['name' => 'Joana Editora']);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito por quem saiu', 'user_id' => $removed->id]);
    ActivityLog::create(['action' => 'created', 'description' => 'Feito pelo sistema', 'user_id' => null]);
    $removed->delete();

    Livewire::test(ActivityLogIndex::class)
        ->assertSeeInOrder(['Feito pelo sistema', 'Sistema', 'Feito por quem saiu', 'Usuário removido'])
        ->assertDontSee('Joana Editora');
});

test('the list shows how long ago each action happened in Portuguese', function () {
    $this->travelTo('2026-12-02 12:00:00');
    $admin = actingAsRole('Super Administrador');
    Carbon::setLocale('en');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro de horas atrás', 'user_id' => $admin->id]);
    $log->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

    Livewire::test(ActivityLogIndex::class)
        ->assertSee('há 3 horas')
        ->assertDontSee('hours ago');
});

test('the list goes back to the last page after the last page is emptied', function () {
    $admin = actingAsRole('Super Administrador');
    foreach (range(1, 11) as $number) {
        $log = ActivityLog::create(['action' => 'created', 'description' => sprintf('Registro %02d', $number), 'user_id' => $admin->id]);
        $log->forceFill(['created_at' => now()->subMinutes($number)])->saveQuietly();
    }
    $lastPageLog = ActivityLog::where('description', 'Registro 11')->first();

    Livewire::test(ActivityLogIndex::class)
        ->call('gotoPage', 2)
        ->assertSee('Registro 11')
        ->set('selected', [$lastPageLog->id])
        ->call('bulkDelete')
        ->assertSet('paginators.page', 1)
        ->assertSee('Registro 01')
        ->assertSee('Registro 10')
        ->assertDontSee('Nenhuma atividade encontrada.');
});

test('deleting the selected records removes only them and tells the user', function () {
    $admin = actingAsRole('Super Administrador');
    $first = ActivityLog::create(['action' => 'created', 'description' => 'Primeiro a sair', 'user_id' => $admin->id]);
    $second = ActivityLog::create(['action' => 'created', 'description' => 'Segundo a sair', 'user_id' => $admin->id]);
    $kept = ActivityLog::create(['action' => 'created', 'description' => 'Fica no histórico', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('selected', [$first->id, $second->id])
        ->call('bulkDelete')
        ->assertSet('selected', [])
        ->assertDispatched('toast');

    $this->assertModelMissing($first);
    $this->assertModelMissing($second);
    $this->assertModelExists($kept);
});

test('deleting records requires the activity-log.delete permission', function () {
    actingAsRole('Super Administrador');
    $auditor = User::factory()->create();
    Role::create(['name' => 'Auditoria', 'guard_name' => 'web'])->givePermissionTo('activity-log.view');
    $auditor->assignRole('Auditoria');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Não pode sair', 'user_id' => $auditor->id]);
    $this->actingAs($auditor);

    Livewire::test(ActivityLogIndex::class)
        ->set('selected', [$log->id])
        ->call('bulkDelete')
        ->assertForbidden();

    $this->assertModelExists($log);
});

test('the delete button is only offered to who may delete records', function () {
    $admin = actingAsRole('Super Administrador');
    $auditor = User::factory()->create();
    Role::create(['name' => 'Auditoria', 'guard_name' => 'web'])->givePermissionTo('activity-log.view');
    $auditor->assignRole('Auditoria');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro qualquer', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->set('selected', [$log->id])
        ->assertSeeHtml('$wire.bulkDelete()');

    $this->actingAs($auditor);

    Livewire::test(ActivityLogIndex::class)
        ->set('selected', [$log->id])
        ->assertDontSeeHtml('$wire.bulkDelete()');
});
