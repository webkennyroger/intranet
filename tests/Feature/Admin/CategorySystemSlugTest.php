<?php

use App\Livewire\Admin\Categories\CategoryIndex;
use App\Models\Article;
use App\Models\Category;
use Database\Seeders\CategorySeeder;
use Livewire\Livewire;

/**
 * As categorias de sistema (Mural, Notícia e SOS DPEMT) são procuradas pelo
 * slug pelas páginas do site: o servidor não deixa excluí-las nem trocar o
 * slug, e a tela mostra o motivo no lugar do botão de excluir.
 */
const SYSTEM_CATEGORY_DELETE_ERROR = 'Categorias do sistema (Mural, Notícia e SOS DPEMT) não podem ser excluídas: as páginas do site dependem delas.';

test('deleting a system category is refused and the category keeps its articles', function (string $slug) {
    actingAsRole('Administrador');
    $this->seed(CategorySeeder::class);
    $category = Category::where('slug', $slug)->firstOrFail();
    $article = Article::factory()->hasAttached($category)->create();

    Livewire::test(CategoryIndex::class)
        ->call('delete', $category->id)
        ->assertHasErrors(['delete'])
        ->assertSee(SYSTEM_CATEGORY_DELETE_ERROR)
        ->assertNotDispatched('toast');

    expect(Category::where('slug', $slug)->exists())->toBeTrue()
        ->and($article->refresh()->categories->pluck('slug')->all())->toBe([$slug]);
})->with(['mural', 'noticia', 'sos-dpemt']);

test('the refusal message goes away once another category is deleted normally', function () {
    actingAsRole('Administrador');
    $this->seed(CategorySeeder::class);
    $system = Category::where('slug', 'mural')->firstOrFail();
    $regular = Category::factory()->create();

    Livewire::test(CategoryIndex::class)
        ->call('delete', $system->id)
        ->assertHasErrors(['delete'])
        ->call('delete', $regular->id)
        ->assertHasNoErrors()
        ->assertDontSee(SYSTEM_CATEGORY_DELETE_ERROR);

    expect(Category::find($regular->id))->toBeNull();
});

test('changing the slug of a system category is rejected', function (string $slug) {
    actingAsRole('Administrador');
    $this->seed(CategorySeeder::class);
    $category = Category::where('slug', $slug)->firstOrFail();

    Livewire::test(CategoryIndex::class)
        ->call('edit', $category->id)
        ->set('slug', 'outro-identificador')
        ->call('save')
        ->assertHasErrors(['slug'])
        ->assertSee('O identificador de uma categoria do sistema não pode ser alterado.')
        ->assertNotDispatched('toast');

    expect($category->refresh()->slug)->toBe($slug);
})->with(['mural', 'noticia', 'sos-dpemt']);

test('a system category can still be renamed and recolored, keeping its slug', function () {
    actingAsRole('Administrador');
    $this->seed(CategorySeeder::class);
    $category = Category::where('slug', 'noticia')->firstOrFail();

    Livewire::test(CategoryIndex::class)
        ->call('edit', $category->id)
        ->set('name', 'Notícias da Defensoria')
        ->set('color', '#0F766E')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    $category->refresh();
    expect($category->name)->toBe('Notícias da Defensoria')
        ->and($category->color)->toBe('#0F766E')
        ->and($category->slug)->toBe('noticia');
});

test('a regular category can be deleted and its articles stay, just without it', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create();
    $articles = Article::factory()->count(2)->hasAttached($category)->create(['is_published' => true, 'published_at' => now()]);

    Livewire::test(CategoryIndex::class)->call('delete', $category->id)->assertHasNoErrors();

    expect(Category::find($category->id))->toBeNull()
        ->and(Article::whereKey($articles->pluck('id'))->published()->count())->toBe(2)
        ->and($articles->first()->refresh()->categories)->toHaveCount(0);
});

test('the categories page replaces the delete action of system categories with an explanation', function () {
    actingAsRole('Administrador');
    $this->seed(CategorySeeder::class);
    $system = Category::where('slug', 'mural')->firstOrFail();
    $regular = Category::factory()->create();

    $response = $this->get(route('admin.categories.index'));

    $response->assertSee('Categoria do sistema', false)
        ->assertSee("\$wire.delete({$regular->id})", false)
        ->assertDontSee("\$wire.delete({$system->id})", false);
});

test('a duplicate category name shows the error on the name field instead of failing silently', function () {
    actingAsRole('Administrador');
    Category::factory()->create(['name' => 'Avisos', 'slug' => 'avisos']);

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Avisos')
        ->call('save')
        ->assertHasErrors(['slug'])
        ->assertSee('Já existe uma categoria com este nome.');

    expect(Category::where('slug', 'avisos')->count())->toBe(1);
});
