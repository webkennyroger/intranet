<?php

use App\Livewire\Site\Trainings\TrainingsIndex;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Livewire\Livewire;

// Relógio congelado: os testes comparam mês/dia/hora (ex.: "hoje", "neste mês", "últimos 7 dias"),
// e rodar na virada do dia/mês/ano os tornaria instáveis.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00:00'));

test('a guest is redirected to login from the trainings page', function () {
    $this->get(route('trainings.index'))->assertRedirect(route('login'));
});

test('a single link shows its custom label instead of the generic "Acessar"', function () {
    $user = User::factory()->create();
    Training::factory()->create([
        'title' => 'Curso com Rótulo',
        'is_published' => true,
        'links' => [['label' => 'Acessar o Sistema SEI', 'url' => 'https://example.com/sei']],
    ]);

    $this->actingAs($user)->get(route('trainings.index'))->assertSee('Acessar o Sistema SEI');
});

test('a single link without a label falls back to "Acessar"', function () {
    $user = User::factory()->create();
    Training::factory()->create([
        'title' => 'Curso sem Rótulo',
        'is_published' => true,
        'links' => [['label' => null, 'url' => 'https://example.com/sem-rotulo']],
    ]);

    $this->actingAs($user)->get(route('trainings.index'))->assertSee('Acessar');
});

test('only published trainings appear on the trainings page', function () {
    $user = User::factory()->create();
    Training::factory()->create(['title' => 'Publicado', 'is_published' => true]);
    Training::factory()->create(['title' => 'Rascunho', 'is_published' => false]);

    $response = $this->actingAs($user)->get(route('trainings.index'));

    $response->assertSee('Publicado')->assertDontSee('Rascunho');
});

test('searching by keyword filters the trainings list', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Training::factory()->create(['title' => 'LGPD na Prática', 'is_published' => true]);
    Training::factory()->create(['title' => 'Outro Assunto', 'is_published' => true]);

    Livewire::test(TrainingsIndex::class)
        ->set('search', 'LGPD')
        ->assertSee('LGPD na Prática')
        ->assertDontSee('Outro Assunto');
});

test('filtering by category only shows trainings from that folder', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $treinamento = TrainingCategory::factory()->create(['name' => 'Treinamento']);
    $curso = TrainingCategory::factory()->create(['name' => 'Curso']);
    Training::factory()->create(['title' => 'Treinamento 01', 'is_published' => true, 'training_category_id' => $treinamento->id]);
    Training::factory()->create(['title' => 'Curso 02', 'is_published' => true, 'training_category_id' => $curso->id]);

    Livewire::test(TrainingsIndex::class)
        ->call('selectCategory', $treinamento->id)
        ->assertSee('Treinamento 01')
        ->assertDontSee('Curso 02');
});

test('selecting the same category again clears the category filter', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $category = TrainingCategory::factory()->create();

    Livewire::test(TrainingsIndex::class)
        ->call('selectCategory', $category->id)
        ->assertSet('categoryId', (string) $category->id)
        ->call('selectCategory', $category->id)
        ->assertSet('categoryId', '');
});

test('filtering by the last 7 days excludes older trainings', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Training::factory()->create(['title' => 'Recente', 'is_published' => true, 'created_at' => now()->subDays(2)]);
    Training::factory()->create(['title' => 'Antigo', 'is_published' => true, 'created_at' => now()->subDays(20)]);

    Livewire::test(TrainingsIndex::class)
        ->set('period', '7d')
        ->assertSee('Recente')
        ->assertDontSee('Antigo');
});

test('clearing filters resets search, category and period', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $category = TrainingCategory::factory()->create();

    Livewire::test(TrainingsIndex::class)
        ->set('search', 'algo')
        ->set('period', '7d')
        ->call('selectCategory', $category->id)
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('period', '')
        ->assertSet('categoryId', '');
});

test('the trainings list paginates at 10 per page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Training::factory()->count(12)->sequence(fn ($sequence) => ['title' => "Capacitação {$sequence->index}"])->create(['is_published' => true]);

    $component = Livewire::test(TrainingsIndex::class);

    expect($component->instance()->trainings)
        ->toHaveCount(10)
        ->and($component->instance()->trainings->hasMorePages())->toBeTrue();
});

test('only the http and https links of a training are rendered, each opening safely in a new tab', function () {
    $this->actingAs(User::factory()->create());
    Training::factory()->create([
        'is_published' => true,
        'links' => [
            ['label' => 'Link Perigoso', 'url' => 'javascript:alert(document.cookie)'],
            ['label' => 'Material Seguro', 'url' => 'https://cursos.exemplo.com/material'],
        ],
    ]);

    Livewire::test(TrainingsIndex::class)
        ->assertSeeHtml('href="https://cursos.exemplo.com/material"')
        ->assertSeeHtml('target="_blank"')
        ->assertSeeHtml('rel="noopener noreferrer"')
        ->assertSee('Material Seguro')
        ->assertDontSeeHtml('javascript:')
        ->assertDontSee('Link Perigoso');
});

test('numbers the unlabeled links only among the links that are shown', function () {
    $this->actingAs(User::factory()->create());
    Training::factory()->create([
        'is_published' => true,
        'links' => [
            ['label' => null, 'url' => 'javascript:alert(1)'],
            ['label' => null, 'url' => 'https://cursos.exemplo.com/unico'],
        ],
    ]);

    Livewire::test(TrainingsIndex::class)
        ->assertSee('Acessar treinamento')
        ->assertDontSee('Acessar 2');
});

test('a training with only an old javascript link is listed without any link', function () {
    $this->actingAs(User::factory()->create());
    Training::factory()->create([
        'title' => 'Curso com Link Antigo',
        'is_published' => true,
        'links' => [['label' => null, 'url' => 'javascript:alert(1)']],
    ]);

    Livewire::test(TrainingsIndex::class)
        ->assertSee('Curso com Link Antigo')
        ->assertDontSeeHtml('javascript:')
        ->assertDontSee('Acessar treinamento');
});

test('shows the start date of a training as dd/mm/yyyy', function () {
    $this->actingAs(User::factory()->create());
    Training::factory()->create(['is_published' => true, 'starts_at' => '2027-03-15']);

    Livewire::test(TrainingsIndex::class)->assertSee('15/03/2027');
});

test('keys every folder button and training card so the list morphs safely', function () {
    $this->actingAs(User::factory()->create());
    $category = TrainingCategory::factory()->create();
    $training = Training::factory()->create(['is_published' => true]);

    Livewire::test(TrainingsIndex::class)
        ->assertSeeHtml('wire:key="training-folder-'.$category->id.'"')
        ->assertSeeHtml('wire:key="training-card-'.$training->id.'"');
});

test('clearing the filters goes back to the first page', function () {
    $this->actingAs(User::factory()->create());
    Training::factory()->count(12)->create(['title' => 'Capacitação Repetida', 'is_published' => true]);

    Livewire::test(TrainingsIndex::class)
        ->set('search', 'Repetida')
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->call('clearFilters')
        ->assertSet('paginators.page', 1);
});

test('goes back to the last page when the trainings on it are gone', function () {
    $this->actingAs(User::factory()->create());
    $trainings = Training::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Capacitação '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes(30 - $sequence->index),
            'is_published' => true,
        ])
        ->create();

    $component = Livewire::test(TrainingsIndex::class)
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
