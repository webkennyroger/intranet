<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Artigo/notícia publicado no Mural. Controla curtidas por usuário e
 * expõe o scope `published` para esconder rascunhos do público.
 */
class Article extends Model
{
    use HasFactory;

    protected $fillable = [
        'author_id', 'title', 'excerpt', 'body',
        'cover_color', 'cover_icon', 'cover_label', 'featured_image',
        'custom_fields', 'is_published', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'custom_fields' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Comentários de nível superior (as respostas ficam em cada
     * comentário->replies, não aqui — só um nível de resposta).
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->whereNull('parent_id')->orderBy('created_at');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * Autor do artigo. Usuários usam soft delete e a consulta normal esconde
     * os excluídos: nesse caso a relação devolve um autor "Usuário removido"
     * (e não null), para nenhuma página quebrar ao ler `->author->name`.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withDefault(['name' => 'Usuário removido']);
    }

    public function featuredImageUrl(): ?string
    {
        return $this->featured_image ? Storage::url($this->featured_image) : null;
    }

    /**
     * Usuários que curtiram o artigo (tabela polimórfica `likes`).
     */
    public function likedByUsers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'likeable', 'likes')->withTimestamps();
    }

    public function isLikedBy(User $user): bool
    {
        return $this->likedByUsers()->where('user_id', $user->id)->exists();
    }

    /**
     * Conta uma visualização sem mexer no `updated_at` (abrir o artigo não é
     * editá-lo) nem disparar eventos do model.
     */
    public function incrementViews(): void
    {
        static::withoutTimestamps(fn () => $this->incrementQuietly('views_count'));
    }

    /**
     * Acrescenta à consulta a contagem de curtidas (`liked_by_users_count`) e
     * se o usuário informado curtiu (`is_liked`), para os cards das listagens
     * mostrarem as duas coisas sem uma consulta extra por artigo.
     */
    public function scopeWithLikeState(Builder $query, ?int $userId): Builder
    {
        return $query->withCount('likedByUsers')
            ->withExists(['likedByUsers as is_liked' => fn (Builder $likes) => $likes->where('users.id', $userId)]);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->where('published_at', '<=', now());
    }

    /**
     * Tags mais usadas entre as matérias publicadas, usado pelo widget
     * "Explore por tags" repetido em todas as páginas de artigos. A tag é
     * só o nome da categoria — conta pela relação ao vivo, não pelo campo
     * `tags` (uma cópia preenchida só ao salvar, que fica desatualizada
     * para matérias antigas nunca resalvas).
     *
     * @return Collection<int, string>
     */
    public static function popularTags(int $limit = 15): Collection
    {
        return Category::query()
            ->whereHas('articles', fn ($query) => $query->published())
            ->withCount(['articles' => fn ($query) => $query->published()])
            ->orderByDesc('articles_count')
            ->take($limit)
            ->get()
            ->pluck('name');
    }

    /**
     * Verdadeiro quando o artigo está marcado como publicado mas a data
     * de publicação ainda não chegou (post agendado para o futuro).
     */
    public function isScheduled(): bool
    {
        return $this->is_published && $this->published_at !== null && $this->published_at->isFuture();
    }

    /**
     * Ícone Font Awesome (sem o prefixo "fa-") correspondente à extensão de
     * um caminho/URL de arquivo — usado nos campos personalizados do tipo
     * "texto" quando o valor é um link para um documento.
     */
    public static function fileIconForPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'file-pdf',
            'doc', 'docx' => 'file-word',
            'ppt', 'pptx' => 'file-powerpoint',
            'xls', 'xlsx', 'csv' => 'file-excel',
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg' => 'file-image',
            'mp4', 'mov', 'webm', 'avi' => 'file-video',
            'mp3', 'wav', 'ogg' => 'file-audio',
            default => 'file',
        };
    }
}
