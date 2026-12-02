<?php

use App\Livewire\Site\Forum\ForumIndex;
use App\Livewire\Site\Forum\ForumShow;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Models\User;
use Database\Seeders\AclSeeder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

test('any authenticated user can view the forum', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('forum.index'))->assertOk();
});

test('any authenticated user can create a topic', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(ForumIndex::class)
        ->set('title', 'Dúvida sobre férias')
        ->set('body', 'Como funciona o processo de solicitação de férias?')
        ->call('createTopic')
        ->assertHasNoErrors();

    expect(ForumTopic::where('title', 'Dúvida sobre férias')->first())
        ->not->toBeNull()
        ->author_id->toBe($user->id);
});

test('any authenticated user can reply to a topic', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->set('replyBody', 'Também tenho essa dúvida.')
        ->call('addReply')
        ->assertHasNoErrors();

    expect($topic->replies()->where('author_id', $user->id)->exists())->toBeTrue();
});

test('a user cannot edit another user\'s reply', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $topic = ForumTopic::factory()->create();
    $reply = ForumReply::factory()->for($topic, 'topic')->for($otherUser, 'author')->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('editReply', $reply->id)
        ->assertSet('editingReplyId', null);
});

test('a user can delete their own topic', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->for($user, 'author')->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('deleteTopic');

    expect(ForumTopic::find($topic->id))->toBeNull();
});

test('a user cannot delete another user\'s topic', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $topic = ForumTopic::factory()->for($otherUser, 'author')->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('deleteTopic');

    expect(ForumTopic::find($topic->id))->not->toBeNull();
});

test('a Super Administrador can delete any topic as a moderator', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $otherUser = User::factory()->create();
    $topic = ForumTopic::factory()->for($otherUser, 'author')->create();

    Livewire::actingAs($admin)->test(ForumShow::class, ['topic' => $topic])
        ->call('deleteTopic');

    expect(ForumTopic::find($topic->id))->toBeNull();
});

test('an Administrador (not Super Administrador) cannot delete another user\'s topic', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $otherUser = User::factory()->create();
    $topic = ForumTopic::factory()->for($otherUser, 'author')->create();

    Livewire::actingAs($admin)->test(ForumShow::class, ['topic' => $topic])
        ->call('deleteTopic');

    expect(ForumTopic::find($topic->id))->not->toBeNull();
});

test('creating a topic saves it without the surrounding spaces, opens it and announces it with a toast', function () {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test(ForumIndex::class)
        ->set('title', "  Dúvida sobre férias \n")
        ->set('body', "\n\n  Como funciona a solicitação?  ")
        ->call('createTopic')
        ->assertHasNoErrors();

    $topic = ForumTopic::sole();
    $component->assertRedirect(route('forum.show', $topic));
    expect($topic->title)->toBe('Dúvida sobre férias')
        ->and($topic->body)->toBe('Como funciona a solicitação?')
        ->and(session('toast'))->toMatchArray(['title' => 'Fórum', 'message' => 'Tópico criado com sucesso.', 'variant' => 'success']);
});

test('creating a topic rejects a blank, too short or too long title and message', function (string $title, string $body, string $rule) {
    Livewire::actingAs(User::factory()->create())->test(ForumIndex::class)
        ->set('title', $title)
        ->set('body', $body)
        ->call('createTopic')
        ->assertHasErrors(['title' => $rule, 'body' => $rule]);

    expect(ForumTopic::count())->toBe(0);
})->with([
    'empty' => ['', '', 'required'],
    'only spaces' => ['     ', '     ', 'required'],
    'only line breaks' => ["\n\n\n", "\n\n\n", 'required'],
    'shorter than the minimum' => ['ab', 'ab', 'min'],
    'shorter than the minimum once the spaces are removed' => ['  ab  ', "\n ab \n", 'min'],
    'longer than the maximum' => [str_repeat('a', 256), str_repeat('a', 5001), 'max'],
]);

test('creating a topic explains the errors in Portuguese under the fields', function () {
    Livewire::actingAs(User::factory()->create())->test(ForumIndex::class)
        ->call('createTopic')
        ->assertSee('O campo título é obrigatório.')
        ->assertSee('O campo mensagem é obrigatório.');
});

test('replying saves the reply without the surrounding spaces, clears the field and announces it with a toast', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->set('replyBody', "  Também tenho essa dúvida.\n")
        ->call('addReply')
        ->assertHasNoErrors()
        ->assertSet('replyBody', '')
        ->assertDispatched('toast', title: 'Fórum', message: 'Resposta enviada com sucesso.', variant: 'success');

    expect($topic->replies()->sole())
        ->body->toBe('Também tenho essa dúvida.')
        ->author_id->toBe($user->id);
});

test('replying rejects a blank, too short or too long reply', function (string $body, string $rule) {
    $topic = ForumTopic::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(ForumShow::class, ['topic' => $topic])
        ->set('replyBody', $body)
        ->call('addReply')
        ->assertHasErrors(['replyBody' => $rule]);

    expect($topic->replies()->count())->toBe(0);
})->with([
    'empty' => ['', 'required'],
    'only spaces' => ['     ', 'required'],
    'only line breaks' => ["\n\n\n", 'required'],
    'shorter than the minimum' => ['a', 'min'],
    'shorter than the minimum once the spaces are removed' => ['  a  ', 'min'],
    'longer than the maximum' => [str_repeat('a', 5001), 'max'],
]);

test('replying explains the error in Portuguese under the field', function () {
    $topic = ForumTopic::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(ForumShow::class, ['topic' => $topic])
        ->call('addReply')
        ->assertSee('O campo resposta é obrigatório.');
});

test('an author can edit their own reply', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->create();
    $reply = ForumReply::factory()->for($topic, 'topic')->for($user, 'author')->create(['body' => 'Texto original']);

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('editReply', $reply->id)
        ->assertSet('editingReplyBody', 'Texto original')
        ->set('editingReplyBody', "  Texto corrigido \n")
        ->call('updateReply')
        ->assertHasNoErrors()
        ->assertSet('editingReplyId', null)
        ->assertDispatched('toast', title: 'Fórum', message: 'Resposta atualizada com sucesso.', variant: 'success');

    expect($reply->fresh()->body)->toBe('Texto corrigido');
});

test('editing a reply explains the error in Portuguese under the field and keeps the original text', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->create();
    $reply = ForumReply::factory()->for($topic, 'topic')->for($user, 'author')->create(['body' => 'Texto original']);

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('editReply', $reply->id)
        ->set('editingReplyBody', '   ')
        ->call('updateReply')
        ->assertHasErrors(['editingReplyBody' => 'required'])
        ->assertSee('O campo resposta é obrigatório.')
        ->assertSet('editingReplyId', $reply->id);

    expect($reply->fresh()->body)->toBe('Texto original');
});

test('a user cannot update another user\'s reply by forging the editing reply id', function () {
    $reply = ForumReply::factory()->create(['body' => 'Texto original']);

    Livewire::actingAs(User::factory()->create())->test(ForumShow::class, ['topic' => $reply->topic])
        ->set('editingReplyId', $reply->id)
        ->set('editingReplyBody', 'Texto adulterado')
        ->call('updateReply')
        ->assertForbidden();

    expect($reply->fresh()->body)->toBe('Texto original');
});

test('an author can delete their own reply', function () {
    $user = User::factory()->create();
    $reply = ForumReply::factory()->for($user, 'author')->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $reply->topic])
        ->call('deleteReply', $reply->id)
        ->assertDispatched('toast', title: 'Fórum', message: 'Resposta excluída com sucesso.', variant: 'danger');

    $this->assertModelMissing($reply);
});

test('a user cannot delete another user\'s reply by calling the action directly', function () {
    $reply = ForumReply::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(ForumShow::class, ['topic' => $reply->topic])
        ->call('deleteReply', $reply->id)
        ->assertForbidden();

    $this->assertModelExists($reply);
});

test('a Super Administrador can delete any reply as a moderator', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Super Administrador');
    $reply = ForumReply::factory()->create();

    Livewire::actingAs($admin)->test(ForumShow::class, ['topic' => $reply->topic])
        ->call('deleteReply', $reply->id);

    $this->assertModelMissing($reply);
});

test('an Administrador (not Super Administrador) cannot delete another user\'s reply', function () {
    $this->seed(AclSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $reply = ForumReply::factory()->create();

    Livewire::actingAs($admin)->test(ForumShow::class, ['topic' => $reply->topic])
        ->call('deleteReply', $reply->id)
        ->assertForbidden();

    $this->assertModelExists($reply);
});

test('the delete buttons only show for the author and for the moderator', function () {
    $this->seed(AclSeeder::class);
    $topic = ForumTopic::factory()->create();
    ForumReply::factory()->for($topic, 'topic')->create();
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Administrador');

    $this->actingAs(User::factory()->create())->get(route('forum.show', $topic))
        ->assertOk()
        ->assertDontSeeHtml('$wire.deleteTopic()')
        ->assertDontSeeHtml('$wire.deleteReply(');

    $reply = $topic->replies()->sole();

    $this->actingAs($superAdmin)->get(route('forum.show', $topic))
        ->assertSeeHtml("confirmAction('Confirma a exclusão deste tópico e de todas as respostas?', () => \$wire.deleteTopic())")
        ->assertSeeHtml("confirmAction('Confirma a exclusão desta resposta?', () => \$wire.deleteReply({$reply->id}))");
});

test('deleting a topic also deletes its replies and leaves the replies of other topics alone', function () {
    $user = User::factory()->create();
    $topic = ForumTopic::factory()->for($user, 'author')->has(ForumReply::factory()->count(2), 'replies')->create();
    $replyOfAnotherTopic = ForumReply::factory()->create();

    Livewire::actingAs($user)->test(ForumShow::class, ['topic' => $topic])
        ->call('deleteTopic')
        ->assertRedirect(route('forum.index'));

    $this->assertModelMissing($topic);
    expect(ForumReply::pluck('id')->all())->toBe([$replyOfAnotherTopic->id])
        ->and(session('toast'))->toMatchArray(['title' => 'Fórum', 'message' => 'Tópico excluído com sucesso.', 'variant' => 'danger']);
});

test('topics, replies and author names are shown as plain text with the HTML escaped', function () {
    $author = User::factory()->create(['name' => '<b>Autor Ousado</b>']);
    $topic = ForumTopic::factory()->for($author, 'author')->create([
        'title' => '<script>alert("titulo")</script>',
        'body' => '<img src=x onerror=alert("corpo")>',
    ]);
    ForumReply::factory()->for($topic, 'topic')->for($author, 'author')->create(['body' => '<script>alert("resposta")</script>']);
    actingAsRole('Administrador');

    foreach ([route('forum.index'), route('forum.show', $topic), route('admin.forum.index')] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('<img src=x', false)
            ->assertDontSee('<b>Autor Ousado</b>', false);
    }

    $this->get(route('forum.show', $topic))
        ->assertSee('&lt;script&gt;alert(&quot;titulo&quot;)&lt;/script&gt;', false)
        ->assertSee('&lt;img src=x onerror=alert(&quot;corpo&quot;)&gt;', false)
        ->assertSee('&lt;script&gt;alert(&quot;resposta&quot;)&lt;/script&gt;', false)
        ->assertSee('&lt;b&gt;Autor Ousado&lt;/b&gt;', false);
});

test('the topic list and the topic page show the dates as DD/MM/YYYY HH:mm', function () {
    $topic = ForumTopic::factory()->create(['created_at' => '2026-03-05 14:07:00']);
    ForumReply::factory()->for($topic, 'topic')->create(['created_at' => '2026-03-06 09:30:00']);
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->get(route('forum.index'))
        ->assertSee('05/03/2026 14:07');

    $this->actingAs($viewer)->get(route('forum.show', $topic))
        ->assertSee('05/03/2026 14:07')
        ->assertSee('06/03/2026 09:30');
});

test('the topic list goes back to the last page when the requested page no longer exists', function () {
    ForumTopic::factory()
        ->count(11)
        ->sequence(fn ($sequence) => [
            'title' => 'Tópico '.str_pad((string) ($sequence->index + 1), 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes($sequence->index),
        ])
        ->create();

    $this->actingAs(User::factory()->create())
        ->get(route('forum.index', ['page' => 5]))
        ->assertOk()
        ->assertSee('Tópico 11')
        ->assertDontSee('Nenhum tópico criado ainda');
});

test('the topic list and the topic page do not lazy load authors', function () {
    $topics = ForumTopic::factory()->count(3)->create();
    ForumReply::factory()->count(3)->for($topics->first(), 'topic')->create();
    $viewer = User::factory()->create();

    Model::preventLazyLoading();

    try {
        $this->actingAs($viewer)->get(route('forum.index'))->assertOk();
        $this->actingAs($viewer)->get(route('forum.show', $topics->first()))->assertOk();
    } finally {
        Model::preventLazyLoading(false);
    }
});
