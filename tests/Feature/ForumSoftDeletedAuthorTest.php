<?php

use App\Livewire\Site\Forum\ForumShow;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Livewire\Livewire;

// Usuários usam SoftDeletes: ao excluir o autor, os tópicos e respostas dele
// continuam no Fórum, assinados como "Usuário removido" (sem expor o nome da
// conta excluída) em vez de derrubar a página com erro 500.

test('the forum list shows "Usuário removido" for a topic whose author was deleted', function () {
    $author = User::factory()->create(['name' => 'Maria Desligada']);
    ForumTopic::factory()->for($author, 'author')->create(['title' => 'Dúvida sobre o ponto']);
    $author->delete();

    $this->actingAs(User::factory()->create())
        ->get(route('forum.index'))
        ->assertOk()
        ->assertSee('Dúvida sobre o ponto')
        ->assertSee('Usuário removido')
        ->assertDontSee('Maria Desligada');
});

test('the topic page shows "Usuário removido" for a topic and a reply whose authors were deleted', function () {
    $topicAuthor = User::factory()->create(['name' => 'Carlos Desligado']);
    $replyAuthor = User::factory()->create(['name' => 'Ana Desligada']);
    $topic = ForumTopic::factory()->for($topicAuthor, 'author')->create();
    ForumReply::factory()->for($topic, 'topic')->for($replyAuthor, 'author')->create(['body' => 'Resposta antiga']);
    $topicAuthor->delete();
    $replyAuthor->delete();

    $this->actingAs(User::factory()->create())
        ->get(route('forum.show', $topic))
        ->assertOk()
        ->assertSeeInOrder(['Usuário removido', 'Usuário removido', 'Resposta antiga'])
        ->assertDontSee('Carlos Desligado')
        ->assertDontSee('Ana Desligada');
});

test('the admin moderation page lists a topic whose author was deleted', function () {
    actingAsRole('Administrador');
    $author = User::factory()->create(['name' => 'Paulo Desligado']);
    ForumTopic::factory()->for($author, 'author')->create(['title' => 'Assunto antigo']);
    $author->delete();

    $this->get(route('admin.forum.index'))
        ->assertOk()
        ->assertSee('Assunto antigo')
        ->assertSee('Usuário removido')
        ->assertDontSee('Paulo Desligado');
});

test('the topic page keeps working after interactions when its author was deleted', function () {
    $this->seed(AclSeeder::class);
    $author = User::factory()->create();
    $topic = ForumTopic::factory()->for($author, 'author')->create();
    $author->delete();
    $moderator = User::factory()->create();
    $moderator->assignRole('Super Administrador');

    $component = Livewire::actingAs($moderator)->test(ForumShow::class, ['topic' => $topic])
        ->assertSee('Usuário removido')
        ->set('replyBody', 'Ainda vale a pergunta.')
        ->call('addReply')
        ->assertHasNoErrors()
        ->assertSee('Ainda vale a pergunta.')
        ->assertSee('Usuário removido');

    expect($topic->replies()->count())->toBe(1);

    $component->call('deleteTopic')->assertRedirect(route('forum.index'));

    $this->assertModelMissing($topic);
});

test('a restored author gets the name back on the topics and replies', function () {
    $author = User::factory()->create(['name' => 'Beatriz Restaurada']);
    $topic = ForumTopic::factory()->for($author, 'author')->create();
    ForumReply::factory()->for($topic, 'topic')->for($author, 'author')->create();
    $author->delete();
    $author->restore();

    $this->actingAs(User::factory()->create())
        ->get(route('forum.show', $topic))
        ->assertOk()
        ->assertSee('Beatriz Restaurada')
        ->assertDontSee('Usuário removido');
});
