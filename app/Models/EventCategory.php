<?php

namespace App\Models;

use Database\Factories\EventCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Categoria de evento: aparece como um chip arrastável na barra lateral do
 * calendário admin (ver EventIndex) — soltar um desses sobre um dia cria um
 * evento já ligado a ela, com o nome e a cor do chip — e define a cor com
 * que os eventos dela aparecem (Event::colorHex()), então editar a cor aqui
 * reflete em todos eles. Excluir a categoria não apaga os eventos: eles
 * ficam sem categoria e passam a usar a cor própria ou a cor padrão.
 */
class EventCategory extends Model
{
    /** @use HasFactory<EventCategoryFactory> */
    use HasFactory;

    protected $table = 'categories';

    protected $fillable = ['name', 'color', 'order'];

    /**
     * Valor padrão de "type" pra linhas novas — não pode ser um listener de
     * "creating" porque seeders rodados com WithoutModelEvents (ex.:
     * DatabaseSeeder) desligam esse evento, e todo registro acabaria
     * gravado com o "default" da coluna em vez do tipo certo.
     */
    protected $attributes = ['type' => 'event'];

    /**
     * "categories" guarda as categorias de 4 módulos diferentes, distinguidos
     * pela coluna "type" — esse scope garante que este model só veja/crie
     * as do tipo "event".
     */
    protected static function booted(): void
    {
        static::addGlobalScope(fn ($query) => $query->where('type', 'event'));
    }
}
