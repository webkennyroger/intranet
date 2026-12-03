<?php

namespace App\Livewire\Site\Forum;

use App\Livewire\Concerns\ThrottlesWrites;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Página de um tópico do fórum: mostra as respostas, permite a qualquer
 * usuário responder, ao autor editar ou excluir a própria resposta e o
 * próprio tópico, e ao Super Administrador moderar (excluir o tópico ou a
 * resposta de qualquer usuário). Os botões só aparecem para quem pode, mas
 * cada ação confere a permissão de novo no servidor.
 */
class ForumShow extends Component
{
    use ThrottlesWrites;

    public ForumTopic $topic;

    #[Validate('required|string|min:2|max:5000', as: 'resposta')]
    public string $replyBody = '';

    public ?int $editingReplyId = null;

    public string $editingReplyBody = '';

    public function mount(ForumTopic $topic): void
    {
        $this->topic = $topic;
    }

    private function canModerate(): bool
    {
        return auth()->user()->hasRole('Super Administrador');
    }

    /**
     * Os espaços das pontas saem antes de validar (ver ForumIndex::createTopic).
     */
    public function addReply(): void
    {
        if ($this->tooManyWrites('forum')) {
            return;
        }

        $this->replyBody = trim($this->replyBody);
        $this->validate();

        ForumReply::create([
            'forum_topic_id' => $this->topic->id,
            'author_id' => auth()->id(),
            'body' => $this->replyBody,
        ]);

        $this->reset(['replyBody']);
        $this->dispatch('toast', title: 'Fórum', message: 'Resposta enviada com sucesso.', variant: 'success');
    }

    /**
     * Exclui o tópico; as respostas saem junto pela chave estrangeira com
     * `on delete cascade` de `forum_replies.forum_topic_id`.
     */
    public function deleteTopic(): void
    {
        abort_unless($this->topic->author_id === auth()->id() || $this->canModerate(), 403);

        $this->topic->delete();

        session()->flash('toast', ['title' => 'Fórum', 'message' => 'Tópico excluído com sucesso.', 'variant' => 'danger']);
        $this->redirect(route('forum.index'));
    }

    public function editReply(int $replyId): void
    {
        $reply = $this->topic->replies()->findOrFail($replyId);
        abort_unless($reply->author_id === auth()->id(), 403);

        $this->editingReplyId = $replyId;
        $this->editingReplyBody = $reply->body;
    }

    public function cancelEditReply(): void
    {
        $this->editingReplyId = null;
        $this->editingReplyBody = '';
    }

    /**
     * `editingReplyId` é uma propriedade pública (o cliente pode alterá-la),
     * por isso a autoria é conferida aqui de novo, e não só em editReply().
     */
    public function updateReply(): void
    {
        if ($this->tooManyWrites('forum')) {
            return;
        }

        $reply = $this->topic->replies()->findOrFail($this->editingReplyId);
        abort_unless($reply->author_id === auth()->id(), 403);

        $this->editingReplyBody = trim($this->editingReplyBody);
        $this->validate(['editingReplyBody' => 'required|string|min:2|max:5000'], attributes: ['editingReplyBody' => 'resposta']);

        $reply->update(['body' => $this->editingReplyBody]);
        $this->cancelEditReply();
        $this->dispatch('toast', title: 'Fórum', message: 'Resposta atualizada com sucesso.', variant: 'success');
    }

    public function deleteReply(int $replyId): void
    {
        $reply = $this->topic->replies()->findOrFail($replyId);
        abort_unless($reply->author_id === auth()->id() || $this->canModerate(), 403);

        $reply->delete();
        $this->dispatch('toast', title: 'Fórum', message: 'Resposta excluída com sucesso.', variant: 'danger');
    }

    public function render()
    {
        return view('livewire.site.forum.forum-show', [
            'replies' => $this->topic->replies()->with('author')->get(),
            'canModerate' => $this->canModerate(),
        ]);
    }
}
