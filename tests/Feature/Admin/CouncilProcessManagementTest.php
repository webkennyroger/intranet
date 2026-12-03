<?php

use App\Livewire\Admin\Council\CouncilProcessForm;
use App\Livewire\Admin\Council\CouncilProcessIndex;
use App\Models\CouncilProcess;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * Autentica um usuário de um papel personalizado que só enxerga o Conselho
 * Superior (council.view): sem criar, editar, publicar nem excluir.
 */
function actingAsCouncilViewer(): User
{
    test()->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Leitor do Conselho', 'guard_name' => 'web']);
    $role->givePermissionTo('council.view');
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

test('a Defensor can view the council admin page', function () {
    actingAsRole('Defensor');

    $this->get(route('admin.council.index'))->assertStatus(200);
});

test('an Administrador is forbidden from the council admin page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.council.index'))->assertStatus(403);
});

test('creating a council process stores it without a link by default', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '2026.0.000000001-0')
        ->set('subject', 'Assunto de teste')
        ->set('assignedTo', 'Fulano de Tal')
        ->set('interestedParty', 'Interessado de Teste')
        ->call('save')
        ->assertHasNoErrors();

    $process = CouncilProcess::where('sei_number', '2026.0.000000001-0')->first();
    expect($process)->not->toBeNull()
        ->and($process->subject)->toBe('Assunto de teste')
        ->and($process->external_url)->toBeNull()
        ->and($process->is_published)->toBeTrue();
});

test('creating a council process with a link stores it', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '2026.0.000000002-1')
        ->set('subject', 'Assunto com link')
        ->set('assignedTo', 'Fulano de Tal')
        ->set('interestedParty', 'Interessado de Teste')
        ->set('externalUrl', 'https://sei.mt.gov.br/processo/123')
        ->call('save')
        ->assertHasNoErrors();

    $process = CouncilProcess::where('sei_number', '2026.0.000000002-1')->first();
    expect($process->external_url)->toBe('https://sei.mt.gov.br/processo/123');
});

test('an invalid external url is rejected', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '2026.0.000000003-2')
        ->set('subject', 'Assunto')
        ->set('assignedTo', 'Fulano')
        ->set('interestedParty', 'Interessado')
        ->set('externalUrl', 'isso não é um link')
        ->call('save')
        ->assertHasErrors(['externalUrl']);

    expect(CouncilProcess::where('sei_number', '2026.0.000000003-2')->exists())->toBeFalse();
});

test('an external url with a scheme other than http or https is rejected', function (string $url) {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '2026.0.000000007-6')
        ->set('subject', 'Assunto')
        ->set('assignedTo', 'Fulano')
        ->set('interestedParty', 'Interessado')
        ->set('externalUrl', $url)
        ->call('save')
        ->assertHasErrors(['externalUrl' => 'url']);

    expect(CouncilProcess::count())->toBe(0);
})->with([
    'ftp' => 'ftp://sei.mt.gov.br/processo/1',
    'file' => 'file://servidor/pasta/processo.pdf',
    'javascript' => 'javascript://sei.mt.gov.br/%0Aalert(1)',
]);

test('creating a council process without the required fields is rejected', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '')
        ->call('save')
        ->assertHasErrors(['seiNumber', 'subject', 'assignedTo', 'interestedParty']);

    $this->assertDatabaseCount('council_processes', 0);
});

test('the validation messages of the form name each field in Portuguese', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessForm::class)
        ->set('externalUrl', 'isso não é um link')
        ->call('save')
        ->assertSee('O campo número do processo SEI é obrigatório.')
        ->assertSee('O campo assunto é obrigatório.')
        ->assertSee('O campo relator/atribuído é obrigatório.')
        ->assertSee('O campo interessado é obrigatório.')
        ->assertSee('O campo link do SEI tem um formato inválido.');
});

test('editing an existing council process updates it', function () {
    actingAsRole('Defensor');
    $process = CouncilProcess::factory()->create(['subject' => 'Assunto Antigo']);

    Livewire::test(CouncilProcessForm::class, ['process' => $process])
        ->set('subject', 'Assunto Novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($process->refresh()->subject)->toBe('Assunto Novo');
});

test('a non-Defensor cannot create or update a council process directly', function () {
    test()->seed(AclSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('Administrador');
    test()->actingAs($user);

    Livewire::test(CouncilProcessForm::class)
        ->set('seiNumber', '2026.0.000000004-3')
        ->set('subject', 'Assunto')
        ->set('assignedTo', 'Fulano')
        ->set('interestedParty', 'Interessado')
        ->call('save')
        ->assertStatus(403);
});

test('a user who can only view the council is forbidden from editing a process', function () {
    actingAsCouncilViewer();
    $process = CouncilProcess::factory()->create(['subject' => 'Assunto Antigo']);

    Livewire::test(CouncilProcessForm::class, ['process' => $process])
        ->set('subject', 'Assunto Novo')
        ->call('save')
        ->assertForbidden();

    expect($process->refresh()->subject)->toBe('Assunto Antigo');
});

test('a user who can only view the council is forbidden from publishing or deleting a process', function (string $action) {
    actingAsCouncilViewer();
    $process = CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)
        ->call($action, $process->id)
        ->assertForbidden();

    $this->assertModelExists($process);
    expect($process->refresh()->is_published)->toBeTrue();
})->with(['togglePublish', 'deleteProcess']);

test('a user who can only view the council is forbidden from the bulk actions', function (string $action) {
    actingAsCouncilViewer();
    $process = CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)
        ->set('selectedProcesses', [$process->id])
        ->call($action)
        ->assertForbidden();

    $this->assertModelExists($process);
    expect($process->refresh()->is_published)->toBeTrue();
})->with(['bulkPublish', 'bulkUnpublish', 'bulkDeleteProcesses']);

test('a user who can only view the council sees no create, edit, publish or delete controls', function () {
    actingAsCouncilViewer();
    $process = CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)
        ->set('selectedProcesses', [$process->id])
        ->assertSee($process->sei_number)
        ->assertDontSeeHtml('wire:click="closeProcessForm"')
        ->assertDontSeeHtml('wire:click="editProcess('.$process->id.')"')
        ->assertDontSeeHtml('wire:click="togglePublish('.$process->id.')"')
        ->assertDontSeeHtml('$wire.deleteProcess('.$process->id.')')
        ->assertDontSeeHtml('wire:click="bulkPublish"')
        ->assertDontSeeHtml('wire:click="bulkUnpublish"')
        ->assertDontSeeHtml('$wire.bulkDeleteProcesses()');
});

test('a Defensor sees the create, edit, publish and delete controls, bulk ones included', function () {
    actingAsRole('Defensor');
    $process = CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)
        ->set('selectedProcesses', [$process->id])
        ->assertSeeHtml('wire:click="closeProcessForm"')
        ->assertSeeHtml('wire:click="editProcess('.$process->id.')"')
        ->assertSeeHtml('wire:click="togglePublish('.$process->id.')"')
        ->assertSeeHtml('$wire.deleteProcess('.$process->id.')')
        ->assertSeeHtml('wire:click="bulkPublish"')
        ->assertSeeHtml('wire:click="bulkUnpublish"')
        ->assertSeeHtml('confirmAction(\'Confirma a exclusão de 1 processo(s) selecionado(s)?\', () => $wire.bulkDeleteProcesses())');
});

test('toggling publish status flips a council process between published and draft', function () {
    actingAsRole('Defensor');
    $process = CouncilProcess::factory()->create(['is_published' => true]);

    Livewire::test(CouncilProcessIndex::class)->call('togglePublish', $process->id);
    expect($process->refresh()->is_published)->toBeFalse();

    Livewire::test(CouncilProcessIndex::class)->call('togglePublish', $process->id);
    expect($process->refresh()->is_published)->toBeTrue();
});

test('deleting a council process removes it', function () {
    actingAsRole('Defensor');
    $process = CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)->call('deleteProcess', $process->id);

    expect(CouncilProcess::find($process->id))->toBeNull();
});

test('bulkPublish publishes only the selected draft processes and leaves others untouched', function () {
    actingAsRole('Defensor');
    $draft1 = CouncilProcess::factory()->create(['is_published' => false]);
    $draft2 = CouncilProcess::factory()->create(['is_published' => false]);
    $notSelected = CouncilProcess::factory()->create(['is_published' => false]);

    Livewire::test(CouncilProcessIndex::class)
        ->set('selectedProcesses', [$draft1->id, $draft2->id])
        ->call('bulkPublish');

    expect($draft1->refresh()->is_published)->toBeTrue()
        ->and($draft2->refresh()->is_published)->toBeTrue()
        ->and($notSelected->refresh()->is_published)->toBeFalse();
});

test('bulkDeleteProcesses removes every selected process and clears the selection', function () {
    actingAsRole('Defensor');
    $process1 = CouncilProcess::factory()->create();
    $process2 = CouncilProcess::factory()->create();

    $component = Livewire::test(CouncilProcessIndex::class)
        ->set('selectedProcesses', [$process1->id, $process2->id])
        ->call('bulkDeleteProcesses');

    expect(CouncilProcess::find($process1->id))->toBeNull()
        ->and(CouncilProcess::find($process2->id))->toBeNull();
    $component->assertSet('selectedProcesses', []);
});

test('toggleSelectAllProcessesOnPage selects then deselects every process on the current page', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->count(3)->create();

    $component = Livewire::test(CouncilProcessIndex::class)->call('toggleSelectAllProcessesOnPage');
    expect($component->get('selectedProcesses'))->toHaveCount(3);

    $component->call('toggleSelectAllProcessesOnPage');
    expect($component->get('selectedProcesses'))->toHaveCount(0);
});

test('searching filters the council processes table by sei number, subject, assigned-to or interested party', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->create(['sei_number' => '2026.0.000000005-4', 'subject' => 'Processo Especial']);
    CouncilProcess::factory()->create(['sei_number' => '2026.0.000000006-5', 'subject' => 'Outro Assunto']);

    Livewire::test(CouncilProcessIndex::class)
        ->set('processSearch', 'Especial')
        ->assertSee('Processo Especial')
        ->assertDontSee('Outro Assunto');
});

test('the council processes table is ordered by sei number, newest first', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->create(['sei_number' => '2024.0.000000001-0']);
    CouncilProcess::factory()->create(['sei_number' => '2025.0.000000002-0']);

    $component = Livewire::test(CouncilProcessIndex::class);

    expect($component->instance()->processes->pluck('sei_number')->all())
        ->toBe(['2025.0.000000002-0', '2024.0.000000001-0']);
});

test('deleting the only process on the last page goes back to the previous page instead of showing an empty list', function () {
    actingAsRole('Defensor');
    $processes = CouncilProcess::factory()
        ->count(11)
        ->sequence(fn ($sequence) => ['sei_number' => '2025.0.'.str_pad((string) $sequence->index, 9, '0', STR_PAD_LEFT).'-0'])
        ->create();
    $lastOnPageTwo = $processes->first();

    $component = Livewire::test(CouncilProcessIndex::class)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee($lastOnPageTwo->sei_number);

    $component->call('deleteProcess', $lastOnPageTwo->id)
        ->assertSet('paginators.page', 1)
        ->assertSee($processes->last()->sei_number)
        ->assertDontSee('Nenhum processo cadastrado ainda.');
});

test('the admin list says none is registered when there are no processes at all', function () {
    actingAsRole('Defensor');

    Livewire::test(CouncilProcessIndex::class)
        ->assertSee('Nenhum processo cadastrado ainda.')
        ->assertDontSee('Nenhum processo encontrado para essa busca.');
});

test('searching with no match says nothing was found instead of saying none is registered', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->create();

    Livewire::test(CouncilProcessIndex::class)
        ->set('processSearch', 'termo que ninguém usa')
        ->assertSee('Nenhum processo encontrado para essa busca.')
        ->assertDontSee('Nenhum processo cadastrado ainda.');
});

test('the sei number of a process with an external url opens the link in a new tab without exposing the opener', function () {
    actingAsRole('Defensor');
    CouncilProcess::factory()->create(['external_url' => 'https://sei.mt.gov.br/processo/abc']);

    Livewire::test(CouncilProcessIndex::class)
        ->assertSeeHtml('href="https://sei.mt.gov.br/processo/abc"')
        ->assertSeeHtml('target="_blank"')
        ->assertSeeHtml('rel="noopener noreferrer"');
});
