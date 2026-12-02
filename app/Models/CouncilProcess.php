<?php

namespace App\Models;

use Database\Factories\CouncilProcessFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Processo SEI do Conselho Superior exibido na página pública, com o
 * número do processo abrindo o link externo do SEI quando cadastrado.
 * O scope `published` esconde os rascunhos do público e o `search` serve
 * à busca da página pública e à do admin.
 */
class CouncilProcess extends Model
{
    /** @use HasFactory<CouncilProcessFactory> */
    use HasFactory;

    protected $fillable = ['sei_number', 'subject', 'assigned_to', 'interested_party', 'external_url', 'is_published'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /**
     * Só os processos publicados: o rascunho existe apenas no admin.
     *
     * @param  Builder<CouncilProcess>  $query
     * @return Builder<CouncilProcess>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Procura o termo no número do SEI, no assunto, no relator/atribuído e no
     * interessado. Os quatro LIKEs ficam num grupo só: sem ele, o OR escaparia
     * dos demais filtros da consulta (como o `published`). O termo vale como
     * texto puro: `%`, `_` e o próprio `!` (o caractere de escape) são
     * escapados em vez de agirem como curingas.
     *
     * @param  Builder<CouncilProcess>  $query
     * @return Builder<CouncilProcess>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(function (Builder $group) use ($grammar, $like): void {
            foreach (['sei_number', 'subject', 'assigned_to', 'interested_party'] as $column) {
                $group->orWhereRaw($grammar->wrap($column)." like ? escape '!'", [$like]);
            }
        });
    }
}
