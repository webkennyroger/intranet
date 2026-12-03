<?php

namespace App\Livewire\Site\Forum;

use App\Livewire\Concerns\ClampsPagination;
use App\Livewire\Concerns\ThrottlesWrites;
use App\Models\ForumTopic;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Página inicial do fórum: lista os tópicos criados pelos usuários,
 * paginados, e permite abrir um novo tópico com título e corpo.
 */
class ForumIndex extends Component
{
    use ClampsPagination, ThrottlesWrites, WithPagination;

    #[Validate('required|string|min:3|max:255')]
    public string $title = '';

    #[Validate('required|string|min:3|max:5000', as: 'mensagem')]
    public string $body = '';

    /**
     * Os espaços das pontas saem antes de validar: assim "   " conta como
     * vazio, o mínimo vale para o texto de verdade e o fórum não mostra
     * quebras de linha no começo da mensagem (o texto é exibido com
     * `whitespace-pre-line`).
     */
    public function createTopic(): void
    {
        if ($this->tooManyWrites('forum')) {
            return;
        }

        $this->title = trim($this->title);
        $this->body = trim($this->body);
        $this->validate();

        $topic = ForumTopic::create([
            'author_id' => auth()->id(),
            'title' => $this->title,
            'body' => $this->body,
        ]);

        $this->reset(['title', 'body']);
        $this->dispatch('close-modal', 'new-topic');

        session()->flash('toast', ['title' => 'Fórum', 'message' => 'Tópico criado com sucesso.', 'variant' => 'success']);
        $this->redirect(route('forum.show', $topic));
    }

    /**
     * Isolada num island (ver forum-index.blade.php): precisa estar
     * acessível via $this-> porque islands não têm acesso a variáveis de
     * view vindas de fora deles, só a propriedades/métodos do componente.
     */
    #[Computed]
    public function topics(): LengthAwarePaginator
    {
        return $this->paginateClamped(ForumTopic::with('author')->withCount('replies')->latest());
    }

    public function render()
    {
        return view('livewire.site.forum.forum-index');
    }
}
