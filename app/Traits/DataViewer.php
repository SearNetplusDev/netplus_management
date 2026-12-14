<?php

namespace App\Traits;

use App\Libraries\CustomQueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trait para habilitar filtrado avanzado, ordenamiento dinámico y paginación en modelos Eloquent.
 *
 * Requiere que el modelo consumidor defina las propiedades `$orderable` y `$allowedFilters`
 * (arreglos de columnas o relaciones permitidas). Utiliza `CustomQueryBuilder` para construir
 * condiciones y soporta ordenamiento por relaciones `BelongsTo` y priorización por grupos.
 */
trait DataViewer
{
    /**
     * Scope local que valida los parámetros de la petición actual, aplica filtros, ordenamiento
     * y devuelve una colección completa (`no_limit`) o un paginador.
     *
     * @param Builder $query Constructor de consulta Eloquent base.
     * @param array{column?: string, values?: array<int, int|string>}|null $priorityOrder Configuración opcional de prioridad por grupos.
     * @return Collection <int, mixed>|LengthAwarePaginator Colección de registros o resultado paginado.
     */
    public function scopeAdvancedFilter(Builder $query, ?array $priorityOrder = null): mixed
    {
        $request = request();
        $processedQuery = $this->process($query, $request->all(), $priorityOrder);

        return $request->boolean('no_limit')
            ? $processedQuery->get()
            : $processedQuery->paginate($request->input('limit', 10));
    }

    /**
     * Valida y aplica los criterios de filtrado y ordenamiento sobre la consulta.
     *
     * @param Builder $query Constructor de la consulta Eloquent.
     * @param array<string, mixed> $data Parámetros de entrada (`order_column`, `order_direction`, `limit`, `filter_match`, `f`).
     * @param array{column?: string, values?: array<int, int|string>}|null $priorityOrder Configuración opcional de prioridad por grupos.
     * @return Builder Consulta con filtros y ordenamientos aplicados.
     */
    public function process(Builder $query, array $data, ?array $priorityOrder = null): Builder
    {
        validator($data, [
            'order_column' => 'sometimes|required|in:' . $this->columnList($this->orderable),
            'order_direction' => 'sometimes|required|in:asc,desc',
            'limit' => 'sometimes|required|integer|min:1',
            'filter_match' => 'sometimes|required|in:and,or',
            'f' => 'sometimes|required|array',
            'f.*.column' => 'required|in:' . $this->columnList($this->allowedFilters),
            'f.*.operator' => 'required_with:f.*.column|in:' . $this->allowedOperators(),
            'f.*.query_1' => 'required',
            'f.*.query_2' => 'required_if:f.*.operator,between,not_between'
        ])->validate();

        $query = (new CustomQueryBuilder)->apply($query, $data);
        $query = $this->applyOrder($query, $data);

        return $this->applyPriorityOrder($query, $priorityOrder);
    }

    /**
     * Aplica el ordenamiento solicitado sobre una columna propia o una columna de una relación `BelongsTo`.
     *
     * Descarta ordenamientos previos (`reorder()`). Si la columna incluye un punto (`relacion.columna`),
     * resuelve el ordenamiento mediante una subconsulta escalar correlacionada.
     *
     * @param Builder $query Constructor de consulta Eloquent.
     * @param array<string, mixed> $data Arreglo de parámetros que puede incluir `order_column` y `order_direction`.
     * @return Builder Consulta con el ordenamiento aplicado.
     */
    protected function applyOrder(Builder $query, array $data): Builder
    {
        if (empty($data['order_column'])) return $query;

        $column = $data['order_column'];
        $direction = $data['order_direction'] ?? 'asc';

        //  Descarta cualquier orderBy previo
        $query->reorder();

        // Columna propia de la tabla
        if (!str_contains($column, '.')) {
            return $query->orderBy($this->getTable() . '.' . $column, $direction);
        }

        [$relationName, $relatedColumn] = explode('.', $column, 2);

        if (!method_exists($this, $relationName)) return $query;

        $relation = $this->$relationName();

        if (!$relation instanceof BelongsTo) return $query;

        $related = $relation->getRelated();

        $subQuery = $related->newQuery()
            ->select($related->getTable() . '.' . $relatedColumn)
            ->whereColumn(
                $related->getTable() . '.' . $relation->getOwnerKeyName(),
                $this->getTable() . '.' . $relation->getForeignKeyName()
            )
            ->limit(1);

        return $query->orderBy($subQuery, $direction);
    }

    /**
     * Antepone un ORDER BY por grupos: los registros cuyo valor de columna
     * esté en 'values' van primero (0), el resto después de (1).
     * Los órdenes existentes se conservan como criterio secundario.
     *
     * @param Builder $query Constructor de consulta Eloquent.
     * @param array{column?: string, values?: array<int, int|string>}|null $priorityOrder Arreglo con `column` y `values` prioritarios.
     *
     * @return Builder Consulta con el criterio de prioridad antepuesto en `orders`.
     */
    protected function applyPriorityOrder(Builder $query, ?array $priorityOrder): Builder
    {
        if (empty($priorityOrder['column']) || empty($priorityOrder['values'])) return $query;

        $baseQuery = $query->getQuery();
        $column = $baseQuery->getGrammar()->wrap($this->getTable() . '.' . $priorityOrder['column']);
        $values = implode(',', array_map('intval', $priorityOrder['values']));
        $priority = [
            'type' => 'Raw',
            'sql' => "CASE WHEN {$column} IN ({$values}) THEN 0 ELSE 1 END",
        ];
        $baseQuery->orders = array_merge([$priority], $baseQuery->orders ?? []);

        return $query;
    }

    /**
     * Convierte un arreglo de nombres de columnas en una cadena separada por comas para reglas `in:`.
     *
     * @param array<int, string> $columns Lista de columnas permitidas.
     *
     * @return string Columnas concatenadas por coma.
     */
    protected function columnList(array $columns): string
    {
        return implode(',', $columns);
    }

    /**
     * Devuelve la lista de operadores de filtrado permitidos, separada por comas.
     *
     * @return string Operadores admitidos por `CustomQueryBuilder`.
     */
    protected function allowedOperators(): string
    {
        return implode(',', [
            'equal_to',
            'not_equal_to',
            'less_than',
            'greater_than',
            'between',
            'not_between',
            'contains',
            'starts_with',
            'ends_with',
            'in_the_past',
            'in_the_next',
            'in_the_period',
            'less_than_count',
            'greater_than_count',
            'equal_to_count',
            'not_equal_to_count',
            //  Operadores de fecha
            'date_equals',
            'date_between',
            'date_greater_than',
            'date_less_than',
            'date_greater_than_or_equal',
            'date_less_than_or_equal',
        ]);
    }
}
