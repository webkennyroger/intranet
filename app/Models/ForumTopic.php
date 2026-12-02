<?php

namespace App\Models;

use Database\Factories\ForumTopicFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tópico do fórum interno aberto por um usuário. Carrega as respostas
 * (`replies`) já em ordem cronológica para montar a thread de discussão.
 */
class ForumTopic extends Model
{
    /** @use HasFactory<ForumTopicFactory> */
    use HasFactory;

    protected $fillable = ['author_id', 'title', 'body'];

    /**
     * Autor do tópico. Usuários usam SoftDeletes e o tópico continua no
     * fórum depois que o autor é excluído: sem `withTrashed()` a consulta não
     * enxerga a conta excluída e o `withDefault` a assina como "Usuário
     * removido" (sem expor o nome dela e sem quebrar as telas que leem
     * `->author->name`). Restaurar o usuário devolve o nome.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withDefault(['name' => 'Usuário removido']);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ForumReply::class)->orderBy('created_at');
    }
}
