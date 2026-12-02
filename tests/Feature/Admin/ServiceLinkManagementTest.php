<?php

use App\Livewire\Admin\Services\ServiceLinkForm;
use App\Livewire\Admin\Services\ServiceLinkIndex;
use App\Models\ServiceLink;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

function actingAsServicesAdmin(): User
{
    test()->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    test()->actingAs($admin);

    return $admin;
}

test('an Administrador can view the services management page', function () {
    actingAsServicesAdmin();

    $this->get(route('admin.services.index'))->assertStatus(200);
});

test('a Defensor is forbidden from the services management page', function () {
    $this->seed(AclSeeder::class);
    $defensor = User::factory()->create();
    $defensor->assignRole('Defensor');

    $this->actingAs($defensor)
        ->get(route('admin.services.index'))
        ->assertStatus(403);
});

test('creating a service link with a valid url succeeds', function () {
    actingAsServicesAdmin();

    // ServiceLinkForm is a separate Livewire component embedded in
    // ServiceLinkIndex's modal via wire:key; exercise it directly here
    // to prove validation + persistence (ServiceLinkIndex itself has no
    // title/icon/url properties of its own to set).
    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Vade Meccum')
        ->set('icon', 'book-open')
        ->set('url', 'https://example.com/vade-meccum')
        ->call('save')
        ->assertHasNoErrors();

    expect(ServiceLink::where('title', 'Vade Meccum')->exists())->toBeTrue();
});

test('creating a service link with an invalid url is rejected', function () {
    actingAsServicesAdmin();

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Link Quebrado')
        ->set('icon', 'link')
        ->set('url', 'not-a-url')
        ->call('save')
        ->assertHasErrors(['url']);

    expect(ServiceLink::where('title', 'Link Quebrado')->exists())->toBeFalse();
});

test('editing an existing service link updates it', function () {
    actingAsServicesAdmin();
    $link = ServiceLink::factory()->create(['title' => 'Nome Antigo']);

    Livewire::test(ServiceLinkForm::class, ['link' => $link])
        ->set('title', 'Nome Novo')
        ->call('save')
        ->assertHasNoErrors();

    expect($link->refresh()->title)->toBe('Nome Novo');
});

test('reordering service links updates each order to match the given sequence', function () {
    actingAsServicesAdmin();
    $first = ServiceLink::factory()->create(['order' => 1]);
    $second = ServiceLink::factory()->create(['order' => 2]);
    $third = ServiceLink::factory()->create(['order' => 3]);

    Livewire::test(ServiceLinkIndex::class)->call('reorder', [$third->id, $first->id, $second->id]);

    expect($third->refresh()->order)->toBe(0)
        ->and($first->refresh()->order)->toBe(1)
        ->and($second->refresh()->order)->toBe(2);
});

test('reordering rejects an id list that does not match the existing service links', function () {
    actingAsServicesAdmin();
    $first = ServiceLink::factory()->create(['order' => 1]);
    $second = ServiceLink::factory()->create(['order' => 2]);

    Livewire::test(ServiceLinkIndex::class)->call('reorder', [$first->id, 999999]);

    expect($first->refresh()->order)->toBe(1)
        ->and($second->refresh()->order)->toBe(2);
});

test('deleting a service link removes it', function () {
    actingAsServicesAdmin();
    $link = ServiceLink::factory()->create();

    Livewire::test(ServiceLinkIndex::class)->call('delete', $link->id);

    expect(ServiceLink::find($link->id))->toBeNull();
});

test('toggling active status flips it', function () {
    actingAsServicesAdmin();
    $link = ServiceLink::factory()->create(['is_active' => true]);

    Livewire::test(ServiceLinkIndex::class)->call('toggleActive', $link->id);

    expect($link->refresh()->is_active)->toBeFalse();
});

test('bulkActivate activates only the selected inactive links and leaves others untouched', function () {
    actingAsServicesAdmin();
    $inactive1 = ServiceLink::factory()->create(['is_active' => false]);
    $inactive2 = ServiceLink::factory()->create(['is_active' => false]);
    $notSelected = ServiceLink::factory()->create(['is_active' => false]);

    Livewire::test(ServiceLinkIndex::class)
        ->set('selected', [$inactive1->id, $inactive2->id])
        ->call('bulkActivate');

    expect($inactive1->refresh()->is_active)->toBeTrue()
        ->and($inactive2->refresh()->is_active)->toBeTrue()
        ->and($notSelected->refresh()->is_active)->toBeFalse();
});

test('bulkDeactivate deactivates only the selected active links', function () {
    actingAsServicesAdmin();
    $active = ServiceLink::factory()->create(['is_active' => true]);
    $notSelected = ServiceLink::factory()->create(['is_active' => true]);

    Livewire::test(ServiceLinkIndex::class)
        ->set('selected', [$active->id])
        ->call('bulkDeactivate');

    expect($active->refresh()->is_active)->toBeFalse()
        ->and($notSelected->refresh()->is_active)->toBeTrue();
});

test('bulkDelete removes every selected service link and clears the selection', function () {
    actingAsServicesAdmin();
    $link1 = ServiceLink::factory()->create();
    $link2 = ServiceLink::factory()->create();

    $component = Livewire::test(ServiceLinkIndex::class)
        ->set('selected', [$link1->id, $link2->id])
        ->call('bulkDelete');

    expect(ServiceLink::find($link1->id))->toBeNull()
        ->and(ServiceLink::find($link2->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('a Defensor cannot bulk activate, deactivate or delete service links', function () {
    $this->seed(AclSeeder::class);
    $defensor = User::factory()->create();
    $defensor->assignRole('Defensor');
    $this->actingAs($defensor);
    $link = ServiceLink::factory()->create(['is_active' => false]);

    Livewire::test(ServiceLinkIndex::class)->set('selected', [$link->id])->call('bulkActivate');
    expect($link->refresh()->is_active)->toBeFalse();

    Livewire::test(ServiceLinkIndex::class)->set('selected', [$link->id])->call('bulkDelete');
    expect(ServiceLink::find($link->id))->not->toBeNull();
});

test('a Defensor cannot delete, toggle active or reorder a single service link', function () {
    $this->seed(AclSeeder::class);
    $defensor = User::factory()->create();
    $defensor->assignRole('Defensor');
    $this->actingAs($defensor);
    $link = ServiceLink::factory()->create(['is_active' => false, 'order' => 1]);
    $other = ServiceLink::factory()->create(['order' => 2]);

    Livewire::test(ServiceLinkIndex::class)->call('toggleActive', $link->id)->assertForbidden();
    expect($link->refresh()->is_active)->toBeFalse();

    Livewire::test(ServiceLinkIndex::class)->call('reorder', [$other->id, $link->id])->assertForbidden();
    expect($link->refresh()->order)->toBe(1);

    Livewire::test(ServiceLinkIndex::class)->call('delete', $link->id)->assertForbidden();
    expect(ServiceLink::find($link->id))->not->toBeNull();
});

test('a Defensor cannot create or update a service link', function () {
    $this->seed(AclSeeder::class);
    $defensor = User::factory()->create();
    $defensor->assignRole('Defensor');
    $this->actingAs($defensor);

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Tentativa Sem Permissão')
        ->set('icon', 'book-open')
        ->set('url', 'https://example.com')
        ->call('save')
        ->assertForbidden();
    expect(ServiceLink::where('title', 'Tentativa Sem Permissão')->exists())->toBeFalse();
});

test('toggleSelectAllOnPage selects then deselects every service link', function () {
    actingAsServicesAdmin();
    ServiceLink::factory()->count(3)->create();

    $component = Livewire::test(ServiceLinkIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(3);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('rejects a service link url whose scheme is not http or https', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Link Perigoso')
        ->set('icon', 'link')
        ->set('url', $url)
        ->call('save')
        ->assertHasErrors(['url']);

    expect(ServiceLink::where('title', 'Link Perigoso')->exists())->toBeFalse();
})->with([
    'javascript' => 'javascript:alert(1)',
    'ftp' => 'ftp://arquivos.exemplo.com/sistema',
    'file' => 'file://servidor/sistema',
    'the seeder placeholder' => '#',
]);

test('accepts a service link url over http and https in any letter case', function (string $url) {
    actingAsRole('Administrador');

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Link Válido')
        ->set('icon', 'link')
        ->set('url', $url)
        ->call('save')
        ->assertHasNoErrors();

    expect(ServiceLink::where('title', 'Link Válido')->sole()->url)->toBe($url);
})->with([
    'http' => 'http://sistema.interno/painel',
    'https in capitals' => 'HTTPS://SISTEMA.EXEMPLO.COM/painel',
]);

test('shows the invalid url and icon errors under their fields with portuguese names', function () {
    actingAsRole('Administrador');

    Livewire::test(ServiceLinkForm::class)
        ->set('title', 'Link Inválido')
        ->set('icon', 'Book Open')
        ->set('url', 'ftp://arquivos.exemplo.com/sistema')
        ->call('save')
        ->assertSee('O campo URL tem um formato inválido.')
        ->assertSee('O campo ícone tem um formato inválido.');
});

test('reordering persists the new sequence starting at zero and confirms it with a toast', function () {
    actingAsRole('Administrador');
    $first = ServiceLink::factory()->create(['order' => 5]);
    $second = ServiceLink::factory()->create(['order' => 7]);

    Livewire::test(ServiceLinkIndex::class)
        ->call('reorder', [$second->id, $first->id])
        ->assertDispatched('toast', title: 'Serviço', message: 'Ordem dos serviços atualizada com sucesso.', variant: 'success');

    expect($second->refresh()->order)->toBe(0)
        ->and($first->refresh()->order)->toBe(1);
});

test('reordering rejects a list that repeats an id', function () {
    actingAsRole('Administrador');
    $first = ServiceLink::factory()->create(['order' => 5]);
    $second = ServiceLink::factory()->create(['order' => 7]);

    Livewire::test(ServiceLinkIndex::class)->call('reorder', [$first->id, $first->id, $second->id])->assertForbidden();

    expect($first->refresh()->order)->toBe(5)
        ->and($second->refresh()->order)->toBe(7);
});

test('reordering rejects a list with ids that are not plain integers', function (array $ids) {
    actingAsRole('Administrador');
    $first = ServiceLink::factory()->create(['order' => 5]);
    $second = ServiceLink::factory()->create(['order' => 7]);

    Livewire::test(ServiceLinkIndex::class)->call('reorder', $ids)->assertForbidden();

    expect($first->refresh()->order)->toBe(5)
        ->and($second->refresh()->order)->toBe(7);
})->with([
    'a nested array' => [[[1], [2]]],
    'a text id' => [['um', 'dois']],
    'an id as a float' => [[1.5, 2.5]],
]);

test('deleting a selected service link also drops it from the selection', function () {
    actingAsRole('Administrador');
    $deleted = ServiceLink::factory()->create();
    $kept = ServiceLink::factory()->create();

    Livewire::test(ServiceLinkIndex::class)
        ->set('selected', [$deleted->id, $kept->id])
        ->call('delete', $deleted->id)
        ->assertSet('selected', [$kept->id]);
});

test('a user who can only view services sees no create, edit, toggle, delete, drag or select controls', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('services.view');
    $this->actingAs($viewer);
    ServiceLink::factory()->create(['title' => 'Serviço Visível']);

    Livewire::test(ServiceLinkIndex::class)
        ->assertSee('Serviço Visível')
        ->assertDontSeeHtml('wire:click="closeForm"')
        ->assertDontSeeHtml('wire:click="edit(')
        ->assertDontSeeHtml('wire:click="toggleActive(')
        ->assertDontSeeHtml('$wire.delete(')
        ->assertDontSeeHtml('data-drag-handle')
        ->assertDontSeeHtml('wire:model.live="selected"');
});

test('an Administrador sees every create, edit, toggle, delete, drag and select control', function () {
    actingAsRole('Administrador');
    ServiceLink::factory()->create();

    Livewire::test(ServiceLinkIndex::class)
        ->assertSeeHtml('wire:click="closeForm"')
        ->assertSeeHtml('wire:click="edit(')
        ->assertSeeHtml('wire:click="toggleActive(')
        ->assertSeeHtml('$wire.delete(')
        ->assertSeeHtml('data-drag-handle')
        ->assertSeeHtml('wire:model.live="selected"');
});
