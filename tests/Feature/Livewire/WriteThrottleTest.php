<?php

use App\Livewire\Site\Forum\ForumIndex;
use App\Livewire\Site\Forum\ForumShow;
use App\Livewire\Site\Mural\ArticleShow;
use App\Livewire\Site\Photos\PhotosIndex;
use App\Models\Article;
use App\Models\Comment;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Ações de escrita do fórum e dos comentários têm limite por usuário (30 por
 * minuto): passou disso, a ação é ignorada e o usuário vê um aviso.
 */

test('o fórum bloqueia a 31ª resposta no mesmo minuto', function () {
    $user = actingAsRole('Defensor');
    $topic = ForumTopic::factory()->create();
    $component = Livewire::test(ForumShow::class, ['topic' => $topic]);

    foreach (range(1, 30) as $i) {
        $component->set('replyBody', "Resposta número {$i}")->call('addReply');
    }

    expect(ForumReply::where('author_id', $user->id)->count())->toBe(30);

    $component->set('replyBody', 'Resposta além do limite')->call('addReply')
        ->assertDispatched('toast', title: 'Muitas ações', message: 'Você fez muitas ações em pouco tempo. Aguarde um instante e tente novamente.', variant: 'danger');

    expect(ForumReply::where('author_id', $user->id)->count())->toBe(30);
});

test('o fórum bloqueia a criação do 31º tópico no mesmo minuto', function () {
    $user = actingAsRole('Defensor');
    $component = Livewire::test(ForumIndex::class);

    foreach (range(1, 30) as $i) {
        $component->set('title', "Tópico número {$i}")->set('body', 'Corpo do tópico')->call('createTopic');
    }

    expect(ForumTopic::where('author_id', $user->id)->count())->toBe(30);

    $component->set('title', 'Tópico além do limite')->set('body', 'Corpo do tópico')->call('createTopic')
        ->assertDispatched('toast', title: 'Muitas ações', message: 'Você fez muitas ações em pouco tempo. Aguarde um instante e tente novamente.', variant: 'danger');

    expect(ForumTopic::where('author_id', $user->id)->count())->toBe(30);
});

test('o limite do fórum é por usuário', function () {
    actingAsRole('Defensor');
    $topic = ForumTopic::factory()->create();
    $component = Livewire::test(ForumShow::class, ['topic' => $topic]);

    foreach (range(1, 31) as $i) {
        $component->set('replyBody', "Resposta número {$i}")->call('addReply');
    }

    $other = User::factory()->create();

    Livewire::actingAs($other)->test(ForumShow::class, ['topic' => $topic])
        ->set('replyBody', 'Resposta de outra pessoa')
        ->call('addReply');

    expect(ForumReply::where('author_id', $other->id)->count())->toBe(1);
});

test('os comentários do Mural bloqueiam a 31ª ação no mesmo minuto', function () {
    $user = actingAsRole('Defensor');
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()->subMinute()]);
    $component = Livewire::test(ArticleShow::class, ['article' => $article]);

    foreach (range(1, 30) as $i) {
        $component->set('newComment', "Comentário {$i}")->call('addComment');
    }

    expect(Comment::where('author_id', $user->id)->count())->toBe(30);

    $component->set('newComment', 'Comentário além do limite')->call('addComment')
        ->assertDispatched('toast', title: 'Muitas ações', message: 'Você fez muitas ações em pouco tempo. Aguarde um instante e tente novamente.', variant: 'danger');

    expect(Comment::where('author_id', $user->id)->count())->toBe(30);
});

test('curtir no Mural também entra no limite de ações', function () {
    actingAsRole('Defensor');
    $article = Article::factory()->create(['is_published' => true, 'published_at' => now()->subMinute()]);
    $component = Livewire::test(ArticleShow::class, ['article' => $article]);

    foreach (range(1, 30) as $i) {
        $component->call('toggleLike');
    }

    // 30 alternâncias terminam sem curtida; a 31ª seria uma curtida, mas é bloqueada.
    $component->call('toggleLike')->assertDispatched('toast', title: 'Muitas ações');

    expect(DB::table('likes')->where('likeable_id', $article->id)->count())->toBe(0);
});

test('repetir a visualização de um vídeo não infla o contador', function () {
    actingAsRole('Defensor');
    $video = Video::factory()->create(['is_published' => true, 'views_count' => 0]);
    $component = Livewire::test(PhotosIndex::class);

    $component->call('incrementVideoViews', $video->id)
        ->call('incrementVideoViews', $video->id)
        ->call('incrementVideoViews', $video->id);

    expect($video->refresh()->views_count)->toBe(1);
});

test('uma resposta de outro tópico não pode ser editada nem excluída por este tópico', function () {
    $user = actingAsRole('Super Administrador');
    $topic = ForumTopic::factory()->create();
    $otherTopic = ForumTopic::factory()->create();
    $foreign = ForumReply::factory()->create(['forum_topic_id' => $otherTopic->id, 'author_id' => $user->id, 'body' => 'Resposta do outro tópico']);

    Livewire::test(ForumShow::class, ['topic' => $topic])->call('editReply', $foreign->id)->assertNotFound();
    Livewire::test(ForumShow::class, ['topic' => $topic])->set('editingReplyId', $foreign->id)->set('editingReplyBody', 'Texto adulterado')->call('updateReply')->assertNotFound();
    Livewire::test(ForumShow::class, ['topic' => $topic])->call('deleteReply', $foreign->id)->assertNotFound();

    expect($foreign->refresh()->body)->toBe('Resposta do outro tópico');
});
