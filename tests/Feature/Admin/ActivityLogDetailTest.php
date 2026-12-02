<?php

use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * O detalhe do histórico mostra o antes e o depois de cada campo alterado.
 * Os valores guardados em `changes` são JSON: texto, número, booleano, nulo e
 * até listas (campos personalizados do artigo, links da capacitação), e a tela
 * precisa mostrar todos eles sem quebrar nem esconder nenhuma mudança.
 */

/**
 * Abre o detalhe de um registro "atualizado" com as alterações informadas.
 *
 * @param  array<string, mixed>  $changes
 */
function openedActivityLogDetail(array $changes): Testable
{
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create([
        'action' => 'updated',
        'description' => 'Registro atualizado',
        'user_id' => $admin->id,
        'changes' => $changes,
    ]);

    return Livewire::test(ActivityLogIndex::class)->call('openDetail', $log->id);
}

test('shows a list value as readable JSON instead of failing to convert the array', function () {
    openedActivityLogDetail([
        'custom_fields' => [
            'old' => [['type' => 'texto', 'label' => 'Edital', 'value' => 'Pregão 11/2026']],
            'new' => [['type' => 'texto', 'label' => 'Edital', 'value' => 'Pregão 12/2026']],
        ],
    ])
        ->assertSee('Campos personalizados')
        ->assertSee('Pregão 11/2026')
        ->assertSee('Pregão 12/2026');
});

test('shows a change from empty to a value instead of hiding it', function () {
    openedActivityLogDetail(['cover_label' => ['old' => null, 'new' => 'Edição especial']])
        ->assertSeeHtmlInOrder(['Rótulo da capa', '—', 'Edição especial']);
});

test('shows a change to empty with a dash in place of the new value', function () {
    openedActivityLogDetail(['description' => ['old' => 'Texto antigo', 'new' => null]])
        ->assertSeeHtmlInOrder(['Descrição', 'Texto antigo', '—']);
});

test('shows a list that was created from nothing', function () {
    openedActivityLogDetail([
        'links' => ['old' => null, 'new' => [['label' => 'Inscrição', 'url' => 'https://cursos.exemplo.com/lgpd']]],
    ])
        ->assertSee('Inscrição')
        ->assertSee('https://cursos.exemplo.com/lgpd');
});

test('shows booleans as Sim and Não', function () {
    openedActivityLogDetail(['is_published' => ['old' => true, 'new' => false]])
        ->assertSeeHtmlInOrder(['Publicado', 'Sim', 'Não']);
});

test('the value component only treats null, empty text and empty lists as empty', function (mixed $value, string $expected) {
    $html = Blade::render('<x-admin.activity-log-value :value="$value" />', ['value' => $value]);

    expect(trim(strip_tags($html)))->toBe($expected);
})->with([
    'null' => [null, '—'],
    'empty text' => ['', '—'],
    'empty list' => [[], '—'],
    'zero' => [0, '0'],
    'zero as text' => ['0', '0'],
    'float' => [2.5, '2.5'],
    'true' => [true, 'Sim'],
    'false' => [false, 'Não'],
]);

test('shows a plain value entry that has no before and after', function () {
    openedActivityLogDetail(['permissions' => 'Todas as permissões concedidas'])
        ->assertSeeHtmlInOrder(['Permissões', 'Todas as permissões concedidas']);
});

test('truncates a long text and offers to expand it', function () {
    $component = openedActivityLogDetail(['body' => ['old' => str_repeat('a', 500), 'new' => str_repeat('b', 500)]]);

    $component->assertSee('ver mais')
        ->assertSee(str_repeat('a', 160).'...')
        ->assertSee(str_repeat('b', 500));
});

test('does not offer to expand a short text', function () {
    openedActivityLogDetail(['title' => ['old' => 'Título curto', 'new' => 'Outro título curto']])
        ->assertSee('Outro título curto')
        ->assertDontSee('ver mais');
});

test('escapes HTML inside the changed values', function () {
    openedActivityLogDetail(['title' => ['old' => 'Antes', 'new' => '<script>alert("xss")</script>']])
        ->assertDontSeeHtml('<script>alert("xss")</script>')
        ->assertSee('<script>alert("xss")</script>');
});

test('shows the date fields as day/month/year in Portuguese', function () {
    openedActivityLogDetail([
        'birth_date' => ['old' => '1990-05-17', 'new' => '1991-06-18'],
        'starts_at' => ['old' => '2026-11-10 09:00:00', 'new' => '2026-11-10 14:30:00'],
    ])
        ->assertSeeHtmlInOrder(['Data de nascimento', '17/05/1990', '18/06/1991', 'Início', '10/11/2026 09:00', '10/11/2026 14:30'])
        ->assertDontSee('1990-05-17')
        ->assertDontSee('2026-11-10');
});

test('shows the old ISO dates already saved in the log as local dates', function () {
    // Antes de o diff() normalizar as datas, o Carbon ia cru para o histórico e
    // virava ISO em UTC (meia-noite de Cuiabá = 04:00Z).
    openedActivityLogDetail(['birth_date' => ['old' => '1990-05-17T04:00:00.000000Z', 'new' => '1990-05-18']])
        ->assertSeeHtmlInOrder(['Data de nascimento', '17/05/1990', '18/05/1990'])
        ->assertDontSee('04:00');
});

test('leaves a date field alone when its value is not a date', function () {
    openedActivityLogDetail(['ends_at' => ['old' => 'a definir', 'new' => null]])
        ->assertSeeHtmlInOrder(['Término', 'a definir', '—']);
});

test('shows the moment of the action in Portuguese', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => $admin->id]);
    $log->forceFill(['created_at' => '2026-12-01 09:05:07'])->saveQuietly();

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSeeHtmlInOrder(['Data/Hora', '01/12/2026 09:05:07']);
});

test('labels every field the admin screens record in Portuguese', function (string $field, string $label) {
    openedActivityLogDetail([$field => ['old' => 'antes', 'new' => 'depois']])
        ->assertSee($label);
})->with([
    'author_id' => ['author_id', 'Autor'],
    'assigned_to' => ['assigned_to', 'Relator/Atribuído'],
    'birth_date' => ['birth_date', 'Data de nascimento'],
    'cover_color' => ['cover_color', 'Cor da capa'],
    'cover_icon' => ['cover_icon', 'Ícone da capa'],
    'cover_image' => ['cover_image', 'Imagem de capa'],
    'cover_label' => ['cover_label', 'Rótulo da capa'],
    'custom_fields' => ['custom_fields', 'Campos personalizados'],
    'document_category_id' => ['document_category_id', 'Pasta'],
    'ends_at' => ['ends_at', 'Término'],
    'event_category_id' => ['event_category_id', 'Categoria'],
    'event_date' => ['event_date', 'Data do evento'],
    'excerpt' => ['excerpt', 'Resumo'],
    'external_url' => ['external_url', 'Link do SEI'],
    'featured_image' => ['featured_image', 'Imagem de destaque'],
    'file_path' => ['file_path', 'Arquivo'],
    'color' => ['color', 'Cor'],
    'icon' => ['icon', 'Ícone'],
    'image_path' => ['image_path', 'Imagem'],
    'interested_party' => ['interested_party', 'Interessado'],
    'links' => ['links', 'Links'],
    'location' => ['location', 'Local'],
    'month' => ['month', 'Mês'],
    'order' => ['order', 'Ordem'],
    'permissions' => ['permissions', 'Permissões'],
    'published_at' => ['published_at', 'Data de publicação'],
    'sei_number' => ['sei_number', 'Número do processo SEI'],
    'starts_at' => ['starts_at', 'Início'],
    'subject' => ['subject', 'Assunto'],
    'training_category_id' => ['training_category_id', 'Pasta'],
    'workload_hours' => ['workload_hours', 'Carga horária'],
]);

test('names the user who did the action', function () {
    $author = User::factory()->create(['name' => 'Joana Editora', 'email' => 'joana@defensoria.test']);
    actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => $author->id]);

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSee('Joana Editora')
        ->assertSee('joana@defensoria.test');
});

test('says the action was done by a removed user, not by the system', function () {
    $author = User::factory()->create(['name' => 'Joana Editora']);
    actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => $author->id]);
    $author->delete();

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSee('Usuário removido')
        ->assertDontSee('Joana Editora')
        ->assertDontSee('Ação do sistema');
});

test('says the action was done by the system when there was no user', function () {
    actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => null]);

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSee('Ação do sistema')
        ->assertDontSee('Usuário removido');
});

test('opening a detail asks the browser to open the modal once the record is loaded', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->assertSet('selectedLogId', $log->id)
        ->assertDispatched('open-modal', fn (string $name, array $params): bool => in_array('activity-log-detail', $params, true));
});

test('opening the detail of a record that no longer exists does not open the modal', function () {
    actingAsRole('Super Administrador');

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', 987654)
        ->assertSet('selectedLogId', null)
        ->assertNotDispatched('open-modal');
});

test('closing the detail clears the selected record', function () {
    $admin = actingAsRole('Super Administrador');
    $log = ActivityLog::create(['action' => 'created', 'description' => 'Registro criado', 'user_id' => $admin->id]);

    Livewire::test(ActivityLogIndex::class)
        ->call('openDetail', $log->id)
        ->call('closeDetail')
        ->assertSet('selectedLogId', null);
});
