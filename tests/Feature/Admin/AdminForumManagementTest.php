<?php

use App\Livewire\Admin\Forum\AdminForumIndex;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

test('an Administrador can view the admin forum moderation page', function () {
    actingAsRole('Administrador');

    $this->get(route('admin.forum.index'))->assertOk();
});

test('a Defensor cannot view the admin forum moderation page', function () {
    actingAsRole('Defensor');

    $this->get(route('admin.forum.index'))->assertForbidden();
});

test('an Administrador can delete any topic from the moderation page', function () {
    actingAsRole('Administrador');
    $topic = ForumTopic::factory()->create();

    Livewire::test(AdminForumIndex::class)->call('delete', $topic->id);

    expect(ForumTopic::find($topic->id))->toBeNull();
});

test('bulkDelete removes every selected topic and clears the selection', function () {
    actingAsRole('Administrador');
    $topic1 = ForumTopic::factory()->create();
    $topic2 = ForumTopic::factory()->create();

    $component = Livewire::test(AdminForumIndex::class)
        ->set('selected', [$topic1->id, $topic2->id])
        ->call('bulkDelete');

    expect(ForumTopic::find($topic1->id))->toBeNull()
        ->and(ForumTopic::find($topic2->id))->toBeNull();
    $component->assertSet('selected', []);
});

test('toggleSelectAllOnPage selects then deselects every topic on the current page', function () {
    actingAsRole('Administrador');
    ForumTopic::factory()->count(3)->create();

    $component = Livewire::test(AdminForumIndex::class)->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(3);

    $component->call('toggleSelectAllOnPage');
    expect($component->get('selected'))->toHaveCount(0);
});

test('searching filters the forum topics table by title', function () {
    actingAsRole('Administrador');
    ForumTopic::factory()->create(['title' => 'Dúvida sobre férias']);
    ForumTopic::factory()->create(['title' => 'Outro Assunto']);

    Livewire::test(AdminForumIndex::class)
        ->set('search', 'férias')
        ->assertSee('Dúvida sobre férias')
        ->assertDontSee('Outro Assunto');
});

test('searching filters the forum topics table by author name', function () {
    actingAsRole('Administrador');
    $marina = User::factory()->create(['name' => 'Marina Souza']);
    ForumTopic::factory()->for($marina, 'author')->create(['title' => 'Escala de plantão']);
    // Autor com nome fixo: o da factory é sorteado (faker pt_BR) e poderia conter "Marina",
    // fazendo o tópico "Outro Assunto" aparecer na busca e o teste falhar de vez em quando.
    ForumTopic::factory()->for(User::factory()->create(['name' => 'Carlos Pereira']), 'author')->create(['title' => 'Outro Assunto']);

    Livewire::test(AdminForumIndex::class)
        ->set('search', 'Marina')
        ->assertSee('Escala de plantão')
        ->assertDontSee('Outro Assunto');
});

test('deleting a topic from the moderation page also deletes its replies and announces it with a toast', function () {
    actingAsRole('Administrador');
    $topic = ForumTopic::factory()->has(ForumReply::factory()->count(2), 'replies')->create();
    $replyOfAnotherTopic = ForumReply::factory()->create();

    Livewire::test(AdminForumIndex::class)
        ->call('delete', $topic->id)
        ->assertDispatched('toast', title: 'Fórum', message: 'Tópico excluído com sucesso.', variant: 'danger');

    $this->assertModelMissing($topic);
    expect(ForumReply::pluck('id')->all())->toBe([$replyOfAnotherTopic->id]);
});

test('bulk deleting topics also deletes their replies and announces how many were removed', function () {
    actingAsRole('Administrador');
    $topics = ForumTopic::factory()->count(2)->has(ForumReply::factory()->count(2), 'replies')->create();
    $replyOfAnotherTopic = ForumReply::factory()->create();

    Livewire::test(AdminForumIndex::class)
        ->set('selected', $topics->pluck('id')->all())
        ->call('bulkDelete')
        ->assertDispatched('toast', title: 'Fórum', message: '2 tópico(s) excluído(s) com sucesso.', variant: 'danger');

    foreach ($topics as $topic) {
        $this->assertModelMissing($topic);
    }
    expect(ForumReply::pluck('id')->all())->toBe([$replyOfAnotherTopic->id]);
});

test('bulkDelete without any selected topic warns instead of announcing a deletion', function () {
    actingAsRole('Administrador');
    $topic = ForumTopic::factory()->create();

    Livewire::test(AdminForumIndex::class)
        ->call('bulkDelete')
        ->assertDispatched('toast', title: 'Fórum', message: 'Nenhum tópico selecionado para excluir.', variant: 'warning');

    $this->assertModelExists($topic);
});

test('deleting a topic from the moderation page takes it out of the selection', function () {
    actingAsRole('Administrador');
    [$deleted, $kept] = ForumTopic::factory()->count(2)->create();

    Livewire::test(AdminForumIndex::class)
        ->set('selected', [$deleted->id, $kept->id])
        ->call('delete', $deleted->id)
        ->assertSet('selected', [$kept->id]);
});

test('an Administrador sees the delete buttons and the selection checkboxes', function () {
    actingAsRole('Administrador');
    $topic = ForumTopic::factory()->create();

    Livewire::test(AdminForumIndex::class)
        ->set('selected', [$topic->id])
        ->assertSeeHtml("confirmAction('Confirma a exclusão deste tópico e de todas as respostas?', () => \$wire.delete({$topic->id}))")
        ->assertSeeHtml('Confirma a exclusão de 1 tópico(s) selecionado(s) e de todas as respostas?')
        ->assertSeeHtml('$wire.bulkDelete()')
        ->assertSeeHtml('wire:model.live="selected"');
});

test('a user with only forum.view cannot delete topics and does not see the delete buttons or the selection checkboxes', function () {
    $this->seed(AclSeeder::class);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('forum.view');
    $this->actingAs($viewer);
    $topic = ForumTopic::factory()->create();

    Livewire::test(AdminForumIndex::class)
        ->assertSee($topic->title)
        ->assertDontSeeHtml('$wire.delete(')
        ->assertDontSeeHtml('wire:model.live="selected"')
        ->call('delete', $topic->id)
        ->assertForbidden();

    Livewire::test(AdminForumIndex::class)
        ->set('selected', [$topic->id])
        ->assertDontSeeHtml('$wire.bulkDelete()')
        ->call('bulkDelete')
        ->assertForbidden();

    $this->assertModelExists($topic);
});

test('the moderation list goes back to the last page after the last topic of the last page is deleted', function () {
    actingAsRole('Administrador');
    $topics = ForumTopic::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Tópico '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes($sequence->index),
        ])
        ->create();

    Livewire::test(AdminForumIndex::class)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->assertSee('Tópico 11')
        ->call('delete', $topics->last()->id)
        ->assertSet('paginators.page', 1)
        ->assertSee('Tópico 01')
        ->assertSee('Tópico 10')
        ->assertDontSee('Nenhum tópico criado ainda');

    $this->assertModelMissing($topics->last());
});

test('the moderation list does not lazy load authors', function () {
    actingAsRole('Administrador');
    ForumTopic::factory()->count(3)->create();

    Model::preventLazyLoading();

    try {
        $this->get(route('admin.forum.index'))->assertOk();
    } finally {
        Model::preventLazyLoading(false);
    }
});
