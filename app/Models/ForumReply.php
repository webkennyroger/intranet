<?php

namespace App\Models;

use Database\Factories\ForumReplyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resposta de um usuário a um tópico do fórum interno.
 */
class ForumReply extends Model
{
    /** @use HasFactory<ForumReplyFactory> */
    use HasFactory;

    protected $fillable = ['forum_topic_id', 'author_id', 'body'];

    /**
     * Autor da resposta. Mesma regra de ForumTopic::author(): se a conta foi
     * excluída (SoftDeletes), a resposta fica assinada como "Usuário removido".
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withDefault(['name' => 'Usuário removido']);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ForumTopic::class, 'forum_topic_id');
    }
}
