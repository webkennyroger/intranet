<?php

use App\Livewire\Admin\Trainings\TrainingForm;
use App\Livewire\Admin\Trainings\TrainingIndex;
use App\Models\ActivityLog;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

test('an Administrador can view the trainings management page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.trainings.index'))->assertStatus(200);
});

test('creating a training saves its link and workload', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'LGPD na Prática')
        ->set('links.0.url', 'https://cursos.exemplo.com/lgpd')
        ->set('workloadHours', '20')
        ->call('save')
        ->assertHasNoErrors();

    $training = Training::where('title', 'LGPD na Prática')->first();
    expect($training)->not->toBeNull()
        ->and($training->links)->toBe([['label' => null, 'url' => 'https://cursos.exemplo.com/lgpd']])
        ->and($training->workload_hours)->toBe(20);
});

test('creating a training without any link is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Sem Link')
        ->set('links.0.url', '')
        ->call('save')
        ->assertHasErrors(['links']);

    expect(Training::where('title', 'Sem Link')->exists())->toBeFalse();
});

test('creating a training with multiple links saves each one with its label', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Curso com Etapas')
        ->set('links.0.label', 'Módulo 1')
        ->set('links.0.url', 'https://cursos.exemplo.com/modulo-1')
        ->call('addLink')
        ->set('links.1.label', 'Módulo 2')
        ->set('links.1.url', 'https://cursos.exemplo.com/modulo-2')
        ->call('save')
        ->assertHasNoErrors();

    $training = Training::where('title', 'Curso com Etapas')->first();
    expect($training->links)->toBe([
        ['label' => 'Módulo 1', 'url' => 'https://cursos.exemplo.com/modulo-1'],
        ['label' => 'Módulo 2', 'url' => 'https://cursos.exemplo.com/modulo-2'],
    ]);
});

test('removeLink discards the link row and blank rows are ignored on save', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Curso com Linha Vazia')
        ->set('links.0.url', 'https://cursos.exemplo.com/unico')
        ->call('addLink')
        ->call('removeLink', 1)
        ->call('save')
        ->assertHasNoErrors();

    $training = Training::where('title', 'Curso com Linha Vazia')->first();
    expect($training->links)->toBe([['label' => null, 'url' => 'https://cursos.exemplo.com/unico']]);
});

test('creating a training with a non-existent category is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Capacitação Qualquer')
        ->set('links.0.url', 'https://cursos.exemplo.com/qualquer')
        ->set('trainingCategoryId', '999999')
        ->call('save')
        ->assertHasErrors(['trainingCategoryId']);

    expect(Training::where('title', 'Capacitação Qualquer')->exists())->toBeFalse();
});

test('creating a training with a valid category saves it', function () {
    actingAsRole('Administrador');
    $category = TrainingCategory::factory()->create();

    Livewire::test(TrainingForm::class)
        ->set('title', 'Capacitação com Pasta')
        ->set('links.0.url', 'https://cursos.exemplo.com/pasta')
        ->set('trainingCategoryId', (string) $category->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Training::where('title', 'Capacitação com Pasta')->first()->training_category_id)->toBe($category->id);
});

test('a Defensor cannot publish a training', function () {
    actingAsRole('Defensor');
    $training = Training::factory()->create(['is_published' => false]);

    Livewire::test(TrainingIndex::class)->call('togglePublish', $training->id);

    expect($training->refresh()->is_published)->toBeFalse();
});

test('an Administrador can delete a training', function () {
    actingAsRole('Administrador');
    $training = Training::factory()->create();

    Livewire::test(TrainingIndex::class)->call('delete', $training->id);

    expect(Training::find($training->id))->toBeNull();
});

test('bulkPublish publishes only the selected draft trainings and leaves others untouched', function () {
    actingAsRole('Administrador');
    $draft1 = Training::factory()->create(['is_published' => false]);
    $draft2 = Training::factory()->create(['is_published' => false]);
    $notSelected = Training::factory()->create(['is_published' => false]);

    Livewire::test(TrainingIndex::class)
        ->set('selected', [$draft1->id, $draft2->id])
        ->call('bulkPublish');

    expect($draft1->refresh()->is_published)->toBeTrue()
        ->and($draft2->refresh()->is_published)->toBeTrue()
        ->and($notSelected->refresh()->is_published)->toBeFalse();
});

test('bulkUnpublish unpublishes only the selected published trainings', function () {
    actingAsRole('Administrador');
    $published = Training::factory()->create(['is_published' => true]);
    $notSelected = Training::factory()->create(['is_published' => true]);

    Livewire::test(TrainingIndex::class)
        ->set('selected', [$published->id])
        ->call('bulkUnpublish');

    expect($published->refresh()->is_published)->toBeFalse()
        ->and($notSelected->refresh()->is_published)->toBeTrue();
});

test('a Defensor cannot bulk publish or bulk unpublish trainings', function () {
    actingAsRole('Defensor');
    $draft = Training::factory()->create(['is_published' => false]);
    $published = Training::factory()->create(['is_published' => true]);

    Livewire::test(TrainingIndex::class)->set('selected', [$draft->id])->call('bulkPublish');
    Livewire::test(TrainingIndex::class)->set('selected', [$published->id])->call('bulkUnpublish');

    expect($draft->refresh()->is_published)->toBeFalse()
        ->and($published->refresh()->is_published)->toBeTrue();
});

test('bulkDelete removes every selected training and clears the selection', function () {
    actingAsRole('Administrador');
    $training1 = Training::factory()->create();
    $training2 = Training::factory()->create();

    $component = Livewire::test(TrainingIndex::class)
        ->set('selected', [$training1->id, $training2->id])
        ->call('bulkDelete');

    expect(Training::find($training1->id))->toBeNull()
        ->and(Training::find($training2->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('a Defensor cannot bulk delete trainings', function () {
    actingAsRole('Defensor');
    $training = Training::factory()->create();

    Livewire::test(TrainingIndex::class)->set('selected', [$training->id])->call('bulkDelete');

    expect(Training::find($training->id))->not->toBeNull();
});

test('toggleSelectAllOnPage selects then deselects every training on the current page', function () {
    actingAsRole('Administrador');
    Training::factory()->count(3)->create();

    $component = Livewire::test(TrainingIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(3);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('searching filters the trainings table by title', function () {
    actingAsRole('Administrador');
    Training::factory()->create(['title' => 'Capacitação em LGPD']);
    Training::factory()->create(['title' => 'Outro Assunto']);

    Livewire::test(TrainingIndex::class)
        ->set('search', 'LGPD')
        ->assertSee('Capacitação em LGPD')
        ->assertDontSee('Outro Assunto');
});

test('rejects a training link whose scheme is not http or https', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Link Perigoso')
        ->set('links.0.url', $url)
        ->call('save')
        ->assertHasErrors(['links.0.url']);

    expect(Training::where('title', 'Link Perigoso')->exists())->toBeFalse();
})->with([
    'javascript' => 'javascript:alert(1)',
    'ftp' => 'ftp://arquivos.exemplo.com/curso.pdf',
    'file' => 'file://servidor/curso.pdf',
]);

test('accepts training links over http and https in any letter case', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Link Válido')
        ->set('links.0.url', $url)
        ->call('save')
        ->assertHasNoErrors();

    expect(Training::where('title', 'Link Válido')->sole()->links)->toBe([['label' => null, 'url' => $url]]);
})->with([
    'http' => 'http://intranet.exemplo.gov.br/curso',
    'https in capitals' => 'HTTPS://CURSOS.EXEMPLO.COM/curso',
]);

test('shows the invalid link error in portuguese under the link field', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Link Perigoso')
        ->set('links.0.url', 'ftp://arquivos.exemplo.com/curso.pdf')
        ->call('save')
        ->assertSee('O campo URL do link tem um formato inválido.');
});

test('shows the workload and start date errors with portuguese field names', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingForm::class)
        ->set('title', 'Campos Inválidos')
        ->set('links.0.url', 'https://cursos.exemplo.com/ok')
        ->set('workloadHours', '0')
        ->set('startsAt', 'amanhã')
        ->call('save')
        ->assertSee('O campo carga horária deve ser pelo menos 1.')
        ->assertSee('O campo data de início deve ser uma data válida.');
});

test('editing a training logs only the fields that really changed, as plain serializable values', function () {
    actingAsRole('Administrador');
    $training = Training::factory()->create([
        'title' => 'Original',
        'description' => 'Descrição fixa',
        'links' => [['label' => null, 'url' => 'https://cursos.exemplo.com/a']],
        'workload_hours' => 10,
        'starts_at' => '2027-03-15',
    ]);

    Livewire::test(TrainingForm::class, ['training' => $training])
        ->set('title', 'Novo título')
        ->set('links.0.label', 'Módulo 1')
        ->call('save')
        ->assertHasNoErrors();

    $log = ActivityLog::where('action', 'updated')->where('subject_id', $training->id)->sole();

    expect($log->changes)->toBe([
        'title' => ['old' => 'Original', 'new' => 'Novo título'],
        'links' => [
            'old' => [['label' => null, 'url' => 'https://cursos.exemplo.com/a']],
            'new' => [['label' => 'Módulo 1', 'url' => 'https://cursos.exemplo.com/a']],
        ],
    ]);
});

test('editing the start date of a training logs both dates as Y-m-d strings', function () {
    actingAsRole('Administrador');
    $training = Training::factory()->create(['starts_at' => '2027-03-15']);

    Livewire::test(TrainingForm::class, ['training' => $training])
        ->set('startsAt', '2027-04-01')
        ->call('save')
        ->assertHasNoErrors();

    $log = ActivityLog::where('action', 'updated')->where('subject_id', $training->id)->sole();

    expect($log->changes)->toBe(['starts_at' => ['old' => '2027-03-15', 'new' => '2027-04-01']]);
});

test('saving a training without changes does not write an update to the activity log', function () {
    actingAsRole('Administrador');
    $training = Training::factory()->create(['starts_at' => '2027-03-15']);

    Livewire::test(TrainingForm::class, ['training' => $training])
        ->call('save')
        ->assertHasNoErrors();

    expect(ActivityLog::where('action', 'updated')->where('subject_id', $training->id)->exists())->toBeFalse();
});

test('a Defensor cannot create or update a training through the form', function () {
    actingAsRole('Defensor');
    $training = Training::factory()->create(['title' => 'Título Original']);

    Livewire::test(TrainingForm::class)
        ->set('title', 'Tentativa Sem Permissão')
        ->set('links.0.url', 'https://cursos.exemplo.com/negado')
        ->call('save')
        ->assertForbidden();

    Livewire::test(TrainingForm::class, ['training' => $training])
        ->set('title', 'Título Alterado')
        ->call('save')
        ->assertForbidden();

    expect(Training::where('title', 'Tentativa Sem Permissão')->exists())->toBeFalse()
        ->and($training->refresh()->title)->toBe('Título Original');
});

test('a user who can only view trainings sees no create, edit, publish, delete or select controls', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('trainings.view');
    $this->actingAs($viewer);
    Training::factory()->create(['title' => 'Capacitação Visível']);

    Livewire::test(TrainingIndex::class)
        ->assertSee('Capacitação Visível')
        ->assertDontSeeHtml('wire:click="closeForm"')
        ->assertDontSeeHtml('wire:click="edit(')
        ->assertDontSeeHtml('wire:click="togglePublish(')
        ->assertDontSeeHtml('$wire.delete(')
        ->assertDontSeeHtml('wire:model.live="selected"');
});

test('an Administrador sees every create, edit, publish, delete and select control', function () {
    actingAsRole('Administrador');
    Training::factory()->create();

    Livewire::test(TrainingIndex::class)
        ->assertSeeHtml('wire:click="closeForm"')
        ->assertSeeHtml('wire:click="edit(')
        ->assertSeeHtml('wire:click="togglePublish(')
        ->assertSeeHtml('$wire.delete(')
        ->assertSeeHtml('wire:model.live="selected"');
});

test('a user who can only view trainings cannot manage the folders', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('trainings.view');
    $this->actingAs($viewer);
    $category = TrainingCategory::factory()->create(['name' => 'Pasta Visível']);

    Livewire::test(TrainingIndex::class)
        ->call('setTab', 'pastas')
        ->assertSee($category->name)
        ->assertDontSeeHtml('wire:click="editCategory(')
        ->assertDontSeeHtml('$wire.deleteCategory(')
        ->assertDontSeeHtml('wire:submit="saveCategory"');
});

test('an Administrador sees the folder edit, delete and form controls', function () {
    actingAsRole('Administrador');
    TrainingCategory::factory()->create();

    Livewire::test(TrainingIndex::class)
        ->call('setTab', 'pastas')
        ->assertSeeHtml('wire:click="editCategory(')
        ->assertSeeHtml('$wire.deleteCategory(')
        ->assertSeeHtml('wire:submit="saveCategory"');
});

test('shows the folder icon and color errors under their fields with portuguese names', function () {
    actingAsRole('Administrador');

    Livewire::test(TrainingIndex::class)
        ->call('setTab', 'pastas')
        ->set('categoryName', 'Pasta Nova')
        ->set('categoryIcon', '')
        ->set('categoryColor', 'azul')
        ->call('saveCategory')
        ->assertSee('O campo ícone é obrigatório.')
        ->assertSee('O campo cor tem um formato inválido.');
});

test('deleting a selected training also drops it from the selection', function () {
    actingAsRole('Administrador');
    $deleted = Training::factory()->create();
    $kept = Training::factory()->create();

    Livewire::test(TrainingIndex::class)
        ->set('selected', [$deleted->id, $kept->id])
        ->call('delete', $deleted->id)
        ->assertSet('selected', [$kept->id]);
});

test('goes back to the last page when the only training on it is deleted', function () {
    actingAsRole('Administrador');
    $trainings = Training::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Capacitação '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes(30 - $sequence->index),
        ])
        ->create();

    Livewire::test(TrainingIndex::class)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Capacitação 01')
        ->call('delete', $trainings[0]->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Capacitação 11')
        ->assertSee('Capacitação 02');
});
