<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Evento institucional com data/hora de início e fim, exibido na
 * agenda/calendário quando publicado — pode ter um link externo (ex.:
 * transmissão ao vivo, formulário de inscrição) e um arquivo anexo pra
 * download (ex.: programação em PDF, planilha, vídeo; os tipos aceitos
 * estão nas regras do EventForm).
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected $fillable = ['order', 'title', 'description', 'location', 'cover_image', 'link', 'file_path', 'starts_at', 'ends_at', 'is_published', 'color', 'event_category_id'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'event_category_id');
    }

    /**
     * Cor principal já configurada em Aparência — usada como padrão pra
     * eventos/categorias novos, pra não destoar da cor de marca escolhida
     * pelo admin.
     */
    public static function defaultColor(): string
    {
        return SiteSetting::current()->primary_color;
    }

    /**
     * Cor efetiva do evento: a da categoria vinculada, se houver —
     * editar a cor da categoria depois reflete em todos os eventos dela —
     * senão a cor própria do evento (eventos sem categoria), senão a
     * cor principal padrão.
     */
    public function colorHex(): string
    {
        return $this->category?->color ?? ($this->color ?: self::defaultColor());
    }

    public function coverImageUrl(): ?string
    {
        return $this->cover_image ? Storage::url($this->cover_image) : null;
    }

    public function fileUrl(): ?string
    {
        return $this->file_path ? Storage::url($this->file_path) : null;
    }

    /**
     * O link só vale como href se for http/https: dado antigo, de antes da
     * validação, pode ter outro esquema (ftp:, file:, data:, javascript:).
     */
    public function safeLink(): ?string
    {
        return filled($this->link) && Str::isUrl($this->link, ['http', 'https']) ? $this->link : null;
    }

    /**
     * Ícone certo pra extensão do arquivo anexo (PDF, Word, Excel, ZIP,
     * vídeo, imagem etc.), igual ao usado na Biblioteca de Mídia.
     */
    public function fileIcon(): string
    {
        $extension = strtolower(pathinfo((string) $this->file_path, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'file-pdf',
            'doc', 'docx' => 'file-word',
            'ppt', 'pptx' => 'file-powerpoint',
            'xls', 'xlsx', 'csv' => 'file-excel',
            'zip', 'rar', '7z' => 'file-zipper',
            'mp4', 'mov', 'avi', 'webm' => 'file-video',
            'jpg', 'jpeg', 'png', 'gif', 'webp' => 'file-image',
            default => 'file-lines',
        };
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }
}
