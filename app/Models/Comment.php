<?php

namespace App\Models;

use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Comentário de um artigo, publicado direto (sem aprovação, igual ao
 * Fórum). Pode ter um "parent" para representar uma resposta a outro
 * comentário — a interface só permite um nível de resposta.
 */
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    protected $fillable = ['article_id', 'author_id', 'parent_id', 'body'];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * Autor do comentário. Usuários usam soft delete e a consulta normal esconde
     * os excluídos: nesse caso a relação devolve um autor "Usuário removido"
     * (e não null), para nenhuma página quebrar ao ler `->author->name`.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withDefault(['name' => 'Usuário removido']);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')->orderBy('created_at');
    }
}
