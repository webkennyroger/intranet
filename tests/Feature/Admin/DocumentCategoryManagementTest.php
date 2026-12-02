<?php

use App\Livewire\Admin\Documents\DocumentIndex;
use App\Models\Category;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

test('an Administrador can create a document category', function () {
    actingAsRole('Administrador');

    Livewire::test(DocumentIndex::class)
        ->set('categoryName', 'Portarias')
        ->set('categoryIcon', 'gavel')
        ->set('categoryColor', '#2563EB')
        ->call('saveCategory')
        ->assertHasNoErrors();

    $category = DocumentCategory::where('name', 'Portarias')->first();
    expect($category)->not->toBeNull()
        ->and($category->slug)->toBe('portarias')
        ->and($category->icon)->toBe('gavel')
        ->and($category->color)->toBe('#2563EB');
});

test('creating a category with a name that already exists is rejected', function () {
    actingAsRole('Administrador');
    DocumentCategory::factory()->create(['name' => 'Portarias', 'slug' => 'portarias']);

    Livewire::test(DocumentIndex::class)
        ->set('categoryName', 'Portarias')
        ->call('saveCategory')
        ->assertHasErrors(['categoryName']);

    expect(DocumentCategory::where('name', 'Portarias')->count())->toBe(1);
});

test('an Administrador can edit a document category', function () {
    actingAsRole('Administrador');
    $category = DocumentCategory::factory()->create(['name' => 'Antigo', 'slug' => 'antigo', 'color' => '#000000']);

    Livewire::test(DocumentIndex::class)
        ->call('editCategory', $category->id)
        ->assertSet('categoryName', 'Antigo')
        ->set('categoryName', 'Novo Nome')
        ->set('categoryColor', '#FF0000')
        ->call('saveCategory')
        ->assertHasNoErrors();

    expect($category->refresh()->name)->toBe('Novo Nome')
        ->and($category->slug)->toBe('novo-nome')
        ->and($category->color)->toBe('#FF0000');
});

test('an Administrador can delete a document category and its documents become unassigned', function () {
    actingAsRole('Administrador');
    $category = DocumentCategory::factory()->create();
    $document = Document::factory()->create(['document_category_id' => $category->id]);

    Livewire::test(DocumentIndex::class)->call('deleteCategory', $category->id);

    expect(DocumentCategory::find($category->id))->toBeNull()
        ->and($document->refresh()->document_category_id)->toBeNull();
});

test('a Defensor cannot create, edit or delete document categories', function () {
    actingAsRole('Defensor');
    $category = DocumentCategory::factory()->create(['name' => 'Original']);

    Livewire::test(DocumentIndex::class)
        ->set('categoryName', 'Nova Pasta')
        ->call('saveCategory');

    expect(DocumentCategory::where('name', 'Nova Pasta')->exists())->toBeFalse();

    Livewire::test(DocumentIndex::class)->call('deleteCategory', $category->id);
    expect(DocumentCategory::find($category->id))->not->toBeNull();
});

test('deleting a document folder keeps all its documents published and without a folder', function () {
    actingAsRole('Administrador');
    $category = DocumentCategory::factory()->create();
    Document::factory()->count(2)->create(['document_category_id' => $category->id, 'is_published' => true]);

    Livewire::test(DocumentIndex::class)->call('deleteCategory', $category->id);

    expect(Document::count())->toBe(2)
        ->and(Document::whereNotNull('document_category_id')->count())->toBe(0)
        ->and(Document::where('is_published', true)->count())->toBe(2);
});

test('creating a folder stores it as a document folder even when an article category has the same slug', function () {
    actingAsRole('Administrador');
    Category::factory()->create(['name' => 'Portarias', 'slug' => 'portarias']);

    Livewire::test(DocumentIndex::class)
        ->set('categoryName', 'Portarias')
        ->call('saveCategory')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('categories', ['name' => 'Portarias', 'slug' => 'portarias', 'type' => 'document']);
    $this->assertDatabaseHas('categories', ['name' => 'Portarias', 'slug' => 'portarias', 'type' => 'article']);
});

test('deleting a category that belongs to another module is not found and keeps it', function () {
    actingAsRole('Administrador');
    $articleCategory = Category::factory()->create(['name' => 'Avisos']);

    Livewire::test(DocumentIndex::class)
        ->call('deleteCategory', $articleCategory->id)
        ->assertNotFound();

    $this->assertDatabaseHas('categories', ['id' => $articleCategory->id, 'type' => 'article']);
});

test('editing a category that belongs to another module is not found', function () {
    actingAsRole('Administrador');
    $articleCategory = Category::factory()->create(['name' => 'Avisos']);

    Livewire::test(DocumentIndex::class)
        ->call('editCategory', $articleCategory->id)
        ->assertNotFound();
});

test('the folders tab only lists document folders', function () {
    actingAsRole('Administrador');
    DocumentCategory::factory()->create(['name' => 'Portarias']);
    Category::factory()->create(['name' => 'Avisos do Mural']);

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertSee('Portarias')
        ->assertDontSee('Avisos do Mural');
});

test('a user with only documents.view sees the folders without any management action', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('documents.view');
    $this->actingAs($viewer);
    $category = DocumentCategory::factory()->create(['name' => 'Portarias']);

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertSee('Portarias')
        ->assertDontSee('Nova pasta')
        ->assertDontSeeHtml('wire:click="editCategory('.$category->id.')"')
        ->assertDontSeeHtml('$wire.deleteCategory('.$category->id.')');
});

test('a user with all folder permissions sees the folder form and the actions of each folder', function () {
    $this->seed(AclSeeder::class);
    $manager = User::factory()->create();
    $manager->givePermissionTo('documents.view', 'documents.create', 'documents.update', 'documents.delete');
    $this->actingAs($manager);
    $category = DocumentCategory::factory()->create(['name' => 'Portarias']);

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertSee('Nova pasta')
        ->assertSeeHtml('wire:click="editCategory('.$category->id.')"')
        ->assertSeeHtml('$wire.deleteCategory('.$category->id.')');
});

test('the folder panel offers editing, not creating, to a user with documents.update only', function () {
    $this->seed(AclSeeder::class);
    $editor = User::factory()->create();
    $editor->givePermissionTo('documents.view', 'documents.update');
    $this->actingAs($editor);
    $category = DocumentCategory::factory()->create(['name' => 'Portarias']);

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertDontSee('Nova pasta')
        ->call('editCategory', $category->id)
        ->assertSee('Editar pasta');
});

test('the folder delete confirmation stays valid JavaScript when the name has quotes and an apostrophe', function () {
    actingAsRole('Administrador');
    DocumentCategory::factory()->create(['name' => 'Pasta d\'Água "Especial"']);
    $backslash = chr(92);

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertDontSeeHtml('@js(')
        ->assertSeeHtml("Pasta d{$backslash}u0027Água {$backslash}u0022Especial{$backslash}u0022");
});

test('shows the folder name, icon and color validation errors once, each in place of its hint', function () {
    actingAsRole('Administrador');

    $component = Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->set('categoryName', '')
        ->set('categoryIcon', '')
        ->set('categoryColor', 'azul')
        ->call('saveCategory')
        ->assertHasErrors(['categoryName' => 'required', 'categoryIcon' => 'required', 'categoryColor' => 'regex'])
        ->assertDontSee('Nome de um ícone do FontAwesome')
        ->assertDontSee('Usada no selo e no ícone desta pasta.');

    $html = $component->html();
    expect(substr_count($html, 'O campo nome é obrigatório.'))->toBe(1)
        ->and(substr_count($html, 'O campo ícone é obrigatório.'))->toBe(1)
        ->and(substr_count($html, 'O campo cor tem um formato inválido.'))->toBe(1);
});

test('shows the folder icon and color hints while the fields have no error', function () {
    actingAsRole('Administrador');

    Livewire::test(DocumentIndex::class)
        ->call('setTab', 'pastas')
        ->assertSee('Nome de um ícone do FontAwesome (fa-solid), sem o prefixo fa-.')
        ->assertSee('Usada no selo e no ícone desta pasta.');
});
