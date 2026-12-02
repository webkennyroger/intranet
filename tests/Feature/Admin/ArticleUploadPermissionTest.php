<?php

use App\Livewire\Admin\Articles\ArticleForm;
use App\Models\Article;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * A imagem do corpo é gravada no disco assim que o arquivo chega
 * (updatedBodyImage), antes de qualquer "Salvar": quem não pode criar (artigo
 * novo) ou editar (artigo existente) não pode gravar arquivos no disco público.
 */

/**
 * Usuário de um papel personalizado que recebe só as permissões informadas.
 *
 * @param  array<int, string>  $permissions
 */
function userAllowedOnArticles(array $permissions): User
{
    test()->seed(AclSeeder::class);

    $role = Role::create(['name' => 'Redator de teste', 'guard_name' => 'web']);
    $role->givePermissionTo($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('a user without permission for the form context gets 403 when sending a body image', function (bool $editing, array $permissions) {
    Storage::fake('public');
    $this->actingAs(userAllowedOnArticles($permissions));
    $parameters = $editing ? ['article' => Article::factory()->create()] : [];

    Livewire::test(ArticleForm::class, $parameters)
        ->set('bodyImage', UploadedFile::fake()->image('foto.jpg'))
        ->assertForbidden()
        ->assertNotDispatched('tiptap-image-inserted');

    expect(Storage::disk('public')->allFiles('articles/body'))->toBe([]);
})->with([
    'new article, no permission at all' => [false, []],
    'new article, only view' => [false, ['articles.view']],
    'new article, update does not cover create' => [false, ['articles.view', 'articles.update']],
    'existing article, only view' => [true, ['articles.view']],
    'existing article, create does not cover update' => [true, ['articles.view', 'articles.create']],
]);

test('a Defensor, who has no article permission, gets 403 when sending a body image', function () {
    Storage::fake('public');
    actingAsRole('Defensor');

    Livewire::test(ArticleForm::class)
        ->set('bodyImage', UploadedFile::fake()->image('foto.jpg'))
        ->assertForbidden();

    expect(Storage::disk('public')->allFiles('articles/body'))->toBe([]);
});

test('a user with the permission for the form context can send a body image', function (bool $editing, array $permissions) {
    Storage::fake('public');
    $this->actingAs(userAllowedOnArticles($permissions));
    $parameters = $editing ? ['article' => Article::factory()->create()] : [];

    Livewire::test(ArticleForm::class, $parameters)
        ->set('bodyImage', UploadedFile::fake()->image('foto.jpg'))
        ->assertOk()
        ->assertDispatched('tiptap-image-inserted');

    expect(Storage::disk('public')->allFiles('articles/body'))->toHaveCount(1);
})->with([
    'new article with articles.create' => [false, ['articles.view', 'articles.create']],
    'existing article with articles.update' => [true, ['articles.view', 'articles.update']],
]);
