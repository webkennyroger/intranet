<?php

use App\Livewire\Admin\Documents\DocumentIndex;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * Cada ação do admin de Documentos confere a permissão no servidor: o botão
 * escondido na tela não basta. Cobre um papel sem nenhuma permissão de
 * documentos (Defensor) e um papel só com `documents.view`.
 */

/**
 * Autentica um usuário com um papel que só tem a permissão de ver documentos.
 */
function actingAsDocumentViewer(): User
{
    test()->seed(AclSeeder::class);
    $role = Role::create(['name' => 'Leitor de documentos', 'guard_name' => 'web']);
    $role->givePermissionTo('documents.view');

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

dataset('roles without document write access', [
    'Defensor' => fn () => actingAsRole('Defensor'),
    'só documents.view' => fn () => actingAsDocumentViewer(),
]);

test('excluir uma pasta de documentos sem permissão dá 403', function (Closure $login) {
    $login();
    $category = DocumentCategory::factory()->create();

    Livewire::test(DocumentIndex::class)->call('deleteCategory', $category->id)->assertForbidden();

    expect(DocumentCategory::find($category->id))->not->toBeNull();
})->with('roles without document write access');

test('criar uma pasta de documentos sem permissão dá 403', function (Closure $login) {
    $login();

    Livewire::test(DocumentIndex::class)
        ->set('categoryName', 'Pasta nova')
        ->set('categoryIcon', 'folder')
        ->set('categoryColor', '#2563EB')
        ->call('saveCategory')
        ->assertForbidden();

    expect(DocumentCategory::where('name', 'Pasta nova')->exists())->toBeFalse();
})->with('roles without document write access');

test('renomear uma pasta de documentos sem permissão dá 403', function (Closure $login) {
    $login();
    $category = DocumentCategory::factory()->create(['name' => 'Pasta original']);

    Livewire::test(DocumentIndex::class)
        ->call('editCategory', $category->id)
        ->set('categoryName', 'Pasta renomeada')
        ->call('saveCategory')
        ->assertForbidden();

    expect($category->refresh()->name)->toBe('Pasta original');
})->with('roles without document write access');

test('publicar ou despublicar um documento sem permissão dá 403', function (Closure $login) {
    $login();
    $document = Document::factory()->create(['is_published' => false]);

    Livewire::test(DocumentIndex::class)->call('togglePublish', $document->id)->assertForbidden();

    expect($document->refresh()->is_published)->toBeFalse();
})->with('roles without document write access');

test('excluir um documento sem permissão dá 403', function (Closure $login) {
    $login();
    $document = Document::factory()->create();

    Livewire::test(DocumentIndex::class)->call('delete', $document->id)->assertForbidden();

    expect(Document::find($document->id))->not->toBeNull();
})->with('roles without document write access');

test('excluir documentos em massa sem permissão dá 403', function (Closure $login) {
    $login();
    $documents = Document::factory()->count(2)->create();

    Livewire::test(DocumentIndex::class)
        ->set('selected', $documents->pluck('id')->all())
        ->call('bulkDelete')
        ->assertForbidden();

    expect(Document::count())->toBe(2);
})->with('roles without document write access');

test('publicar e despublicar documentos em massa sem permissão dá 403', function (Closure $login) {
    $login();
    $document = Document::factory()->create(['is_published' => false]);

    Livewire::test(DocumentIndex::class)->set('selected', [$document->id])->call('bulkPublish')->assertForbidden();
    Livewire::test(DocumentIndex::class)->set('selected', [$document->id])->call('bulkUnpublish')->assertForbidden();

    expect($document->refresh()->is_published)->toBeFalse();
})->with('roles without document write access');

test('um papel com as permissões de documentos continua conseguindo agir', function () {
    actingAsRole('Administrador');
    $document = Document::factory()->create(['is_published' => false]);

    Livewire::test(DocumentIndex::class)->call('togglePublish', $document->id)->assertOk();

    expect($document->refresh()->is_published)->toBeTrue();
});
