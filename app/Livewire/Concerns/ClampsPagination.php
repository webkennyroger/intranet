<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Evita a "página fantasma" depois de excluir: ao apagar o último item da
 * última página (ou filtrar até sobrar menos páginas), a lista continuaria
 * apontando para uma página que não existe mais e apareceria vazia, mesmo
 * com registros nas páginas anteriores. Requer `Livewire\WithPagination` no
 * componente (com ou sem `WithoutUrlPagination`) e substitui o `->paginate()`
 * das propriedades `#[Computed]` que alimentam a lista.
 */
trait ClampsPagination
{
    /**
     * Pagina a consulta; se a página atual passou da última (resultado vazio
     * com página > 1), volta o componente para a última página existente e
     * repete a consulta, devolvendo uma página com itens.
     *
     * @param  Builder<*>|QueryBuilder|Relation<*, *, *>  $query
     * @return LengthAwarePaginator<int, mixed>
     */
    protected function paginateClamped(Builder|QueryBuilder|Relation $query, int $perPage = 10, string $pageName = 'page'): LengthAwarePaginator
    {
        $paginator = (clone $query)->paginate($perPage, ['*'], $pageName);

        if ($paginator->isEmpty() && $paginator->currentPage() > 1) {
            $this->setPage($paginator->lastPage(), $pageName);

            $paginator = (clone $query)->paginate($perPage, ['*'], $pageName);
        }

        return $paginator;
    }
}
