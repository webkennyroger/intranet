<?php

use App\Livewire\Admin\Categories\CategoryIndex;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

test('an Administrador can view the categories management page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.categories.index'))->assertStatus(200);
});

test('creating a category auto-generates the slug from the name', function () {
    actingAsRole('Administrador');

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Comunicados Importantes')
        ->call('save')
        ->assertHasNoErrors();

    $category = Category::where('name', 'Comunicados Importantes')->first();
    expect($category)->not->toBeNull()
        ->and($category->slug)->toBe('comunicados-importantes');
});

test('a Defensor (no categories permission) cannot create, update or delete categories', function () {
    actingAsRole('Defensor');
    $category = Category::factory()->create();

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Tentativa Sem Permissão')
        ->call('save')
        ->assertForbidden();
    expect(Category::where('name', 'Tentativa Sem Permissão')->exists())->toBeFalse();

    Livewire::test(CategoryIndex::class)->call('delete', $category->id)->assertForbidden();
    expect(Category::find($category->id))->not->toBeNull();
});

test('manually editing the slug stops it from following the name', function () {
    actingAsRole('Administrador');

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Avisos')
        ->set('slug', 'avisos-customizado')
        ->set('name', 'Avisos Gerais')
        ->call('save')
        ->assertHasNoErrors();

    $category = Category::where('slug', 'avisos-customizado')->first();
    expect($category)->not->toBeNull()
        ->and($category->name)->toBe('Avisos Gerais');
});

test('creating a category with a duplicate slug is rejected', function () {
    actingAsRole('Administrador');
    Category::factory()->create(['slug' => 'duplicada']);

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Outra')
        ->set('slug', 'duplicada')
        ->call('save')
        ->assertHasErrors(['slug']);

    $this->assertDatabaseMissing('categories', ['name' => 'Outra']);
    expect(Category::where('slug', 'duplicada')->count())->toBe(1);
});

test('editing an existing category updates it and keeps its own slug valid', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create(['name' => 'Antiga', 'slug' => 'antiga']);

    Livewire::test(CategoryIndex::class)
        ->call('edit', $category->id)
        ->assertSet('name', 'Antiga')
        ->set('name', 'Nova')
        ->set('description', 'Resumo novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->refresh()->name)->toBe('Nova')
        ->and($category->slug)->toBe('antiga')
        ->and($category->description)->toBe('Resumo novo');
});

test('deleting a category detaches it from its articles', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create();
    $article = Article::factory()->hasAttached($category)->create();

    Livewire::test(CategoryIndex::class)->call('delete', $category->id);

    expect(Category::find($category->id))->toBeNull()
        ->and($article->refresh()->categories)->toHaveCount(0);
});

test('an article keeps its other categories when only one of them is deleted', function () {
    actingAsRole('Administrador');
    $deleted = Category::factory()->create();
    $kept = Category::factory()->create();
    $article = Article::factory()->create();
    $article->categories()->attach([$deleted->id, $kept->id]);

    Livewire::test(CategoryIndex::class)->call('delete', $deleted->id);

    expect($article->refresh()->categories->pluck('id')->all())->toBe([$kept->id]);
});

test('the category index shows the real article count per category', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create();
    Article::factory()->count(3)->hasAttached($category)->create();

    $response = $this->get(route('admin.categories.index'));

    $response->assertSee($category->name)->assertSee('3 posts');
});

test('creating a category stores the chosen color', function () {
    actingAsRole('Administrador');

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Comunicados')
        ->set('color', '#2563EB')
        ->call('save')
        ->assertHasNoErrors();

    expect(Category::where('name', 'Comunicados')->first()->color)->toBe('#2563EB');
});

test('an invalid color is rejected', function () {
    actingAsRole('Administrador');

    Livewire::test(CategoryIndex::class)
        ->set('name', 'Comunicados')
        ->set('color', 'not-a-color')
        ->call('save')
        ->assertHasErrors(['color']);
});

test('editing a category loads its existing color', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create(['color' => '#059669']);

    Livewire::test(CategoryIndex::class)
        ->call('edit', $category->id)
        ->assertSet('color', '#059669');
});

test('the category index page does not render the slug field or value', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create(['slug' => 'identificador-unico-de-teste']);

    $response = $this->get(route('admin.categories.index'));

    $response->assertDontSee('identificador-unico-de-teste');
});

test('an invalid color shows its error once, on the color field', function () {
    actingAsRole('Administrador');

    $html = Livewire::test(CategoryIndex::class)
        ->set('name', 'Comunicados')
        ->set('color', 'not-a-color')
        ->call('save')
        ->assertHasErrors(['color'])
        ->html();

    expect(substr_count($html, 'O campo cor tem um formato inválido.'))->toBe(1);
});

test('a user who can only view categories sees the list without the form, edit or delete controls', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('categories.view');
    $category = Category::factory()->create(['name' => 'Categoria só para leitura']);

    $this->actingAs($viewer);

    Livewire::test(CategoryIndex::class)
        ->assertSee('Categoria só para leitura')
        ->assertDontSee('Nova categoria')
        ->assertDontSee('Criar categoria')
        ->assertDontSee("wire:click=\"edit({$category->id})\"", false)
        ->assertDontSee("\$wire.delete({$category->id})", false);
});

test('a user who can only update categories gets the form when editing one and loses it after saving', function () {
    $this->seed(AclSeeder::class);
    $editor = User::factory()->create();
    $editor->givePermissionTo(['categories.view', 'categories.update']);
    $category = Category::factory()->create(['name' => 'Antiga']);

    $this->actingAs($editor);

    Livewire::test(CategoryIndex::class)
        ->assertDontSee('Nova categoria')
        ->call('edit', $category->id)
        ->assertSee('Editar categoria')
        ->set('name', 'Atualizada')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDontSee('Editar categoria');

    expect($category->refresh()->name)->toBe('Atualizada');
});

test('a user who can create categories sees the form but not the edit control', function () {
    $this->seed(AclSeeder::class);
    $creator = User::factory()->create();
    $creator->givePermissionTo(['categories.view', 'categories.create']);
    $category = Category::factory()->create();

    $this->actingAs($creator);

    Livewire::test(CategoryIndex::class)
        ->assertSee('Nova categoria')
        ->assertDontSee("wire:click=\"edit({$category->id})\"", false);
});

test('the delete confirmation is a valid script string for a category name with quotes and apostrophes', function () {
    actingAsRole('Administrador');
    $category = Category::factory()->create(['name' => 'Dona\'s "Aspas"']);
    $backslash = chr(92);

    $response = $this->get(route('admin.categories.index'));

    $response->assertOk()
        ->assertDontSee('@js(', false)
        ->assertSee("\$wire.delete({$category->id})", false)
        ->assertDontSee('Dona\'s "Aspas"', false)
        ->assertSee("Dona{$backslash}u0027s {$backslash}u0022Aspas{$backslash}u0022", false);
});
