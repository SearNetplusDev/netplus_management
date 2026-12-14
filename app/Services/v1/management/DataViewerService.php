<?php

namespace App\Services\v1\management;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Servicio orquestador para consultas de tablas y listados con filtros predefinidos (`e`),
 * ordenamiento y `scopeAdvancedFilter`.
 */
class DataViewerService
{
    /**
     * Aplica filtros codificados en JSON dentro del parámetro `e`, define ordenamiento inicial,
     * ejecuta `advancedFilter()` sobre la consulta y devuelve la respuesta JSON bajo la clave `collection`.
     *
     * @param Request $request Petición HTTP con filtros `e`, ordenamiento y parámetros de paginación.
     * @param Builder $query Consulta Eloquent base con relaciones o condiciones previas.
     * @param array<string, callable(Builder, array<mixed>): void> $filterColumns Mapa de nombre de filtro a callback que aplica la condición en `$query`.
     * @param string|null $defaultOrderColumn Columna de ordenamiento por defecto si no viene en la petición.
     * @param string|null $defaultOrderDirection Dirección por defecto (`asc` o `desc`).
     * @param array{column?: string, values?: array<int, int|string>}|null $priorityOrder Prioridad por grupos pasada a `advancedFilter()`.
     *
     * @return JsonResponse Respuesta JSON en formato `{"collection": ...}`.
     */
    public function handle(
        Request $request,
        Builder $query,
        array   $filterColumns = [],
        ?string $defaultOrderColumn = 'status_id',
        ?string $defaultOrderDirection = 'desc',
        ?array  $priorityOrder = null
    ): JsonResponse
    {
        if ($request->has('e')) {
            foreach ($request->e as $filter) {
                if (!isset($filter['column'], $filter['data'])) continue;

                $data = json_decode($filter['data'], true);

                if (!is_array($data) || empty($data)) continue;

                if (isset($filterColumns[$filter['column']])) {
                    $filterColumns[$filter['column']] ($query, $data);
                }
            }
        }

        $orderColumn = $request->input('order_column', $defaultOrderColumn);
        $orderDirection = $request->input('order_direction', $defaultOrderDirection);
        $orderDirection = in_array(strtolower($orderDirection), ['asc', 'desc']) ? strtolower($orderDirection) : 'desc';
        $query->orderBy($orderColumn, $orderDirection);
        $result = $query->advancedFilter($priorityOrder);

        return response()->json(['collection' => $result]);
    }

}
