<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Busca "contém" por LIKE tratando o termo como texto puro: `%`, `_` e o
 * próprio `!` (caractere de escape do padrão) são escapados em vez de agirem
 * como curingas. É o ponto único das buscas das telas Livewire; o LIKE sem
 * acento do SQLite (SqliteUnicodeLike) continua valendo por baixo.
 */
class LikeSearch
{
    /**
     * Padrão LIKE `%termo%` com o termo escapado (escape `!`).
     */
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Restringe a consulta aos registros em que alguma das colunas contém o
     * termo. Os LIKEs ficam num grupo só: o OR não escapa dos demais filtros.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, array $columns, string $term): Builder
    {
        return self::applyPattern($query, $columns, self::pattern($term));
    }

    /**
     * Igual a apply(), mas recebe o padrão já montado por pattern() (para quem
     * reaproveita o mesmo padrão em várias consultas).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public static function applyPattern(Builder $query, array $columns, string $like): Builder
    {
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(function (Builder $group) use ($columns, $grammar, $like): void {
            foreach ($columns as $column) {
                $group->orWhereRaw($grammar->wrap($column)." like ? escape '!'", [$like]);
            }
        });
    }
}
