<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Atalho para um serviço/sistema externo, exibido na página de Serviços
 * enquanto estiver `is_active`, respeitando a ordem definida.
 */
class ServiceLink extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'icon', 'url', 'order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * URL de destino pronta para virar `href`: só devolve o endereço se for
     * http/https (dados antigos podem ter "javascript:" ou outro esquema, e o
     * seeder grava "#" como placeholder até o admin preencher); senão, null.
     * Usa a mesma checagem da regra de validação `url:http,https`.
     */
    public function safeUrl(): ?string
    {
        return Str::isUrl($this->url, ['http', 'https']) ? $this->url : null;
    }
}
