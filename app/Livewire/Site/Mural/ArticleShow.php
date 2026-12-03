<?php

namespace App\Livewire\Site\Mural;

use App\Livewire\Concerns\ThrottlesWrites;
use App\Livewire\Concerns\TogglesLikes;
use App\Models\Article;
use App\Models\Comment;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Página de detalhe de uma matéria do Mural: exibe o artigo publicado,
 * permite curtir/descurtir e comentar (um nível de resposta).
 */
class ArticleShow extends Component
{
    use ThrottlesWrites, TogglesLikes;

    public Article $article;

    #[Validate('required|string|max:2000', as: 'comentário')]
    public string $newComment = '';

    public ?int $replyingToId = null;

    #[Validate('required|string|max:2000', as: 'resposta')]
    public string $newReply = '';

    public function mount(Article $article): void
    {
        // Mesma regra de scopePublished(): um artigo agendado (is_published
        // true, mas published_at no futuro) não pode ser aberto direto pela
        // URL antes da hora, só porque alguém adivinhou/incrementou o id.
        abort_unless($article->is_published && $article->published_at?->isPast(), 404);

        $article->incrementViews();

        $this->article = $article->load('categories', 'author');
    }

    public function toggleLike(): void
    {
        if ($this->tooManyWrites('article')) {
            return;
        }

        $this->toggleLikeFor($this->article, auth()->user());
    }

    public function addComment(): void
    {
        if ($this->tooManyWrites('article')) {
            return;
        }

        $this->validateOnly('newComment');

        Comment::create([
            'article_id' => $this->article->id,
            'author_id' => auth()->id(),
            'body' => $this->newComment,
        ]);

        $this->reset('newComment');
        $this->dispatch('toast', title: 'Comentário', message: 'Comentário publicado com sucesso.', variant: 'success');
    }

    public function startReply(int $commentId): void
    {
        $this->replyingToId = $commentId;
        $this->newReply = '';
    }

    public function cancelReply(): void
    {
        $this->replyingToId = null;
        $this->newReply = '';
    }

    public function addReply(): void
    {
        if ($this->tooManyWrites('article')) {
            return;
        }

        $this->validateOnly('newReply');

        // $replyingToId vem de startReply(), que só recebe o id clicado na
        // tela — confere aqui que esse comentário é mesmo deste artigo e de
        // nível superior (só há um nível de resposta; uma resposta a uma
        // resposta nunca apareceria na tela), pra uma chamada adulterada
        // não criar uma resposta fora do lugar.
        Comment::where('article_id', $this->article->id)->whereNull('parent_id')->findOrFail($this->replyingToId);

        Comment::create([
            'article_id' => $this->article->id,
            'author_id' => auth()->id(),
            'parent_id' => $this->replyingToId,
            'body' => $this->newReply,
        ]);

        $this->cancelReply();
        $this->dispatch('toast', title: 'Comentário', message: 'Resposta publicada com sucesso.', variant: 'success');
    }

    /**
     * Autor do comentário ou Super Administrador — mesma regra já usada
     * na moderação de respostas do Fórum.
     */
    private function canModerate(Comment $comment): bool
    {
        return $comment->author_id === auth()->id() || auth()->user()->hasRole('Super Administrador');
    }

    public function deleteComment(int $commentId): void
    {
        $comment = Comment::where('article_id', $this->article->id)->findOrFail($commentId);

        abort_unless($this->canModerate($comment), 403);

        $comment->delete();

        $this->dispatch(
            'toast',
            title: 'Comentário',
            message: $comment->parent_id === null ? 'Comentário excluído com sucesso.' : 'Resposta excluída com sucesso.',
            variant: 'danger',
        );
    }

    public function render(): View
    {
        $relatedArticles = Article::published()
            ->whereHas('categories', fn ($query) => $query->whereIn('id', $this->article->categories->pluck('id')))
            ->where('id', '!=', $this->article->id)
            ->with('categories', 'author')
            ->latest('published_at')
            ->take(4)
            ->get();

        return view('livewire.site.mural.article-show', [
            'comments' => $this->article->comments()->with(['author', 'replies.author'])->get(),
            'relatedArticles' => $relatedArticles,
            'popularTags' => Article::popularTags(),
        ])->layout('layouts.app', ['title' => $this->article->title]);
    }
}
