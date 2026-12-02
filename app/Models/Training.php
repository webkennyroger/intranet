<?php

namespace App\Models;

use Database\Factories\TrainingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Capacitação/curso divulgado aos usuários, com um ou mais links externos
 * de acesso/inscrição e carga horária, visível quando publicada.
 */
class Training extends Model
{
    /** @use HasFactory<TrainingFactory> */
    use HasFactory;

    protected $fillable = ['training_category_id', 'title', 'description', 'links', 'workload_hours', 'starts_at', 'is_published'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(TrainingCategory::class, 'training_category_id');
    }

    protected function casts(): array
    {
        return [
            'links' => 'array',
            'starts_at' => 'date',
            'is_published' => 'boolean',
        ];
    }

    /**
     * Links de acesso prontos para virar `href`: só os de esquema http/https
     * (dados antigos podem ter "javascript:" ou qualquer outro esquema), cada
     * um normalizado para rótulo (ou null) e URL. Usa a mesma checagem da
     * regra de validação `url:http,https`, então o que o formulário aceita é
     * exatamente o que a página pública mostra como link.
     *
     * @return list<array{label: ?string, url: string}>
     */
    public function safeLinks(): array
    {
        return collect($this->links)
            ->filter(fn (mixed $link): bool => is_array($link) && Str::isUrl($link['url'] ?? null, ['http', 'https']))
            ->map(fn (array $link): array => [
                'label' => is_string($link['label'] ?? null) ? $link['label'] : null,
                'url' => $link['url'],
            ])
            ->values()
            ->all();
    }
}
