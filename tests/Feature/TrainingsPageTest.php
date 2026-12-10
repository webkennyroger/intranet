<?php

use App\Livewire\Site\Trainings\TrainingsIndex;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Livewire\Livewire;

/** Abre a página como um usuário logado e escolhe a pasta, como o clique na aba. */
function trainingsPageWithFolderOpen(TrainingCategory $category)
{
    test()->actingAs(User::factory()->create());

    return Livewire::test(TrainingsIndex::class)->call('selectCategory', $category->id);
}

test('a guest is redirected to login from the trainings page', function () {
    $this->get(route('trainings.index'))->assertRedirect(route('login'));
});

test('the page opens with only the folders and no training listed', function () {
    $category = TrainingCategory::factory()->create(['name' => 'Curso']);
    Training::factory()->create(['title' => 'Curso Escondido', 'is_published' => true, 'training_category_id' => $category->id]);

    $this->actingAs(User::factory()->create())->get(route('trainings.index'))
        ->assertOk()
        ->assertSee('Curso')
        ->assertSee('1 capacitação')
        ->assertSee('Escolha uma categoria acima para ver as capacitações.')
        ->assertDontSee('Curso Escondido')
        ->assertDontSee('Nenhuma capacitação encontrada');
});

test('the page has no keyword search nor period filter', function () {
    TrainingCategory::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('trainings.index'))
        ->assertOk()
        ->assertDontSee('Buscar por palavra-chave')
        ->assertDontSee('Período')
        ->assertDontSee('Limpar filtros');
});

test('a single link shows its custom label instead of the generic "Acessar"', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create([
        'title' => 'Curso com Rótulo',
        'is_published' => true,
        'training_category_id' => $category->id,
        'links' => [['label' => 'Acessar o Sistema SEI', 'url' => 'https://example.com/sei']],
    ]);

    trainingsPageWithFolderOpen($category)->assertSee('Acessar o Sistema SEI');
});

test('a single link without a label falls back to "Acessar"', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create([
        'title' => 'Curso sem Rótulo',
        'is_published' => true,
        'training_category_id' => $category->id,
        'links' => [['label' => null, 'url' => 'https://example.com/sem-rotulo']],
    ]);

    trainingsPageWithFolderOpen($category)->assertSee('Acessar');
});

test('only published trainings of the chosen folder are listed', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create(['title' => 'Publicado', 'is_published' => true, 'training_category_id' => $category->id]);
    Training::factory()->create(['title' => 'Rascunho', 'is_published' => false, 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)->assertSee('Publicado')->assertDontSee('Rascunho');
});

test('choosing a folder only shows trainings from that folder', function () {
    $treinamento = TrainingCategory::factory()->create(['name' => 'Treinamento']);
    $curso = TrainingCategory::factory()->create(['name' => 'Curso']);
    Training::factory()->create(['title' => 'Treinamento 01', 'is_published' => true, 'training_category_id' => $treinamento->id]);
    Training::factory()->create(['title' => 'Curso 02', 'is_published' => true, 'training_category_id' => $curso->id]);

    trainingsPageWithFolderOpen($treinamento)
        ->assertSee('Treinamento 01')
        ->assertDontSee('Curso 02');
});

test('a chosen folder without published trainings shows the empty state', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create(['is_published' => false, 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)
        ->assertSee('Nenhuma capacitação encontrada.')
        ->assertDontSee('Escolha uma categoria acima');
});

test('selecting the same folder again closes the list', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create(['title' => 'Capacitação Aberta', 'is_published' => true, 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)
        ->assertSet('categoryId', (string) $category->id)
        ->assertSee('Capacitação Aberta')
        ->call('selectCategory', $category->id)
        ->assertSet('categoryId', '')
        ->assertDontSee('Capacitação Aberta')
        ->assertSee('Escolha uma categoria acima');
});

test('the chosen folder is marked as pressed', function () {
    $category = TrainingCategory::factory()->create();
    $other = TrainingCategory::factory()->create();

    $html = trainingsPageWithFolderOpen($category)->html();

    expect(substr_count($html, 'aria-pressed="true"'))->toBe(1)
        ->and(substr_count($html, 'aria-pressed="false"'))->toBe(1)
        ->and($html)->toMatch('/wire:key="training-folder-'.$category->id.'"[^>]*aria-pressed="true"/s');
});

test('the trainings list paginates at 10 per page', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->count(12)->sequence(fn ($sequence) => ['title' => "Capacitação {$sequence->index}"])->create(['is_published' => true, 'training_category_id' => $category->id]);

    $component = trainingsPageWithFolderOpen($category);

    expect($component->instance()->trainings)
        ->toHaveCount(10)
        ->and($component->instance()->trainings->hasMorePages())->toBeTrue();
});

test('changing the folder goes back to the first page', function () {
    $category = TrainingCategory::factory()->create();
    $other = TrainingCategory::factory()->create();
    Training::factory()->count(12)->create(['is_published' => true, 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->call('selectCategory', $other->id)
        ->assertSet('paginators.page', 1);
});

test('only the http and https links of a training are rendered, each opening safely in a new tab', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create([
        'is_published' => true,
        'training_category_id' => $category->id,
        'links' => [
            ['label' => 'Link Perigoso', 'url' => 'javascript:alert(document.cookie)'],
            ['label' => 'Material Seguro', 'url' => 'https://cursos.exemplo.com/material'],
        ],
    ]);

    trainingsPageWithFolderOpen($category)
        ->assertSeeHtml('href="https://cursos.exemplo.com/material"')
        ->assertSeeHtml('target="_blank"')
        ->assertSeeHtml('rel="noopener noreferrer"')
        ->assertSee('Material Seguro')
        ->assertDontSeeHtml('javascript:')
        ->assertDontSee('Link Perigoso');
});

test('numbers the unlabeled links only among the links that are shown', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create([
        'is_published' => true,
        'training_category_id' => $category->id,
        'links' => [
            ['label' => null, 'url' => 'javascript:alert(1)'],
            ['label' => null, 'url' => 'https://cursos.exemplo.com/unico'],
        ],
    ]);

    trainingsPageWithFolderOpen($category)
        ->assertSee('Acessar treinamento')
        ->assertDontSee('Acessar 2');
});

test('a training with only an old javascript link is listed without any link', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create([
        'title' => 'Curso com Link Antigo',
        'is_published' => true,
        'training_category_id' => $category->id,
        'links' => [['label' => null, 'url' => 'javascript:alert(1)']],
    ]);

    trainingsPageWithFolderOpen($category)
        ->assertSee('Curso com Link Antigo')
        ->assertDontSeeHtml('javascript:')
        ->assertDontSee('Acessar treinamento');
});

test('shows the start date of a training as dd/mm/yyyy', function () {
    $category = TrainingCategory::factory()->create();
    Training::factory()->create(['is_published' => true, 'starts_at' => '2027-03-15', 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)->assertSee('15/03/2027');
});

test('keys every folder button and training card so the list morphs safely', function () {
    $category = TrainingCategory::factory()->create();
    $training = Training::factory()->create(['is_published' => true, 'training_category_id' => $category->id]);

    trainingsPageWithFolderOpen($category)
        ->assertSeeHtml('wire:key="training-folder-'.$category->id.'"')
        ->assertSeeHtml('wire:key="training-card-'.$training->id.'"');
});

test('goes back to the last page when the trainings on it are gone', function () {
    $category = TrainingCategory::factory()->create();
    $trainings = Training::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Capacitação '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes(30 - $sequence->index),
            'is_published' => true,
            'training_category_id' => $category->id,
        ])
        ->create();

    $component = trainingsPageWithFolderOpen($category)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Capacitação 01');

    $trainings[0]->delete();

    $component->call('$refresh')
        ->assertSet('paginators.page', 1)
        ->assertSee('Capacitação 11')
        ->assertDontSee('Nenhuma capacitação encontrada');
});

test('each folder shows the real count of published trainings inside it', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $category = TrainingCategory::factory()->create(['name' => 'Treinamento']);
    Training::factory()->create(['is_published' => true, 'training_category_id' => $category->id]);
    Training::factory()->create(['is_published' => true, 'training_category_id' => $category->id]);
    Training::factory()->create(['is_published' => false, 'training_category_id' => $category->id]);

    $response = $this->actingAs($user)->get(route('trainings.index'));

    $response->assertSee('Treinamento')->assertSee('2 capacitações');
});
