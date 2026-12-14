<?php

namespace App\Libraries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Carbon\Carbon;

/**
 * Constructor de filtros dinámicos sobre consultas Eloquent.
 *
 * Traduce una estructura de filtros (`f`) y modo de combinación (`and` / `or`) en condiciones
 * SQL sobre columnas directas, relaciones anidadas (`whereHas` / `orWhereHas`) o conteos de relaciones
 * (`has` / `orHas`), soportando comparaciones estándar, rangos, coincidencias de texto (`ILIKE`) y fechas.
 */
class CustomQueryBuilder
{
    /**
     * Aplica todos los filtros definidos en `$data['f']` sobre la consulta proporcionada.
     *
     * @param Builder $query Constructor de consulta Eloquent.
     * @param array<string, mixed> $data Arreglo de parámetros que puede incluir `f` y `filter_match` (`and` u `or`).
     *
     * @return Builder Consulta con los filtros aplicados.
     */
    public function apply(Builder $query, array $data): Builder
    {
        if (!isset($data['f'])) {
            return $query;
        }

        $filterMatch = $data['filter_match'] ?? 'and';

        if ($filterMatch === 'or') {
            $query->where(function ($subQuery) use ($data) {
                foreach ($data['f'] as $index => $field) {
                    if ($index === 0) {
                        $this->applyFilter($subQuery, $field, 'and');
                    } else {
                        $this->applyFilter($subQuery, $field, 'or');
                    }
                }
            });
        } else {
            foreach ($data['f'] as $field) {
                $this->applyFilter($query, $field, 'and');
            }
        }

//        foreach ($data['f'] as $field) {
//            $field['match'] = $field['match'] ?? 'and';
//            $this->applyFilter($query, $field);
//        }
        return $query;
    }

    /**
     * Resuelve si un filtro apunta a una columna directa, una relación o un conteo de relación,
     * y despacha su aplicación al operador correspondiente.
     *
     * @param Builder $query Constructor de consulta Eloquent.
     * @param array{column: string, operator: string, query_1: mixed, query_2?: mixed} $filter Definición del filtro.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return void
     */
    public function applyFilter(Builder $query, array $filter, string $boolean = 'and'): void
    {
        if (str_contains($filter['column'], '.')) {
            $segments = explode('.', $filter['column']);
            $filter['column'] = array_pop($segments);
            $relation = implode('.', $segments);

            if ($filter['column'] === 'count') {
                $this->callOperatorMethod($query, $filter, $relation, $boolean);
            } else {
                $method = $boolean === 'and' ? 'whereHas' : 'orWhereHas';
                $query->$method($relation, function ($query) use ($filter) {
                    $this->callOperatorMethod($query, $filter, null, 'and');
                });
//                $query->whereHas($relation, function ($query) use ($filter) {
//                    $this->callOperatorMethod($query, $filter);
//                });
            }
        } else {
            $this->callOperatorMethod($query, $filter, null, $boolean);
        }
    }

    /**
     * Convierte el operador en `snake_case` a `camelCase` e invoca el método correspondiente si existe.
     *
     * @param Builder $query Constructor de consulta Eloquent.
     * @param array{column: string, operator: string, query_1: mixed, query_2?: mixed} $filter Definición del filtro.
     * @param string|null $relation Nombre de la relación (en dot notation) cuando se evalúan conteos.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return void
     */
    public function callOperatorMethod(Builder $query, array $filter, ?string $relation = null, string $boolean = 'and'): void
    {
        $method = Str::camel($filter['operator']);
        if (method_exists($this, $method)) {
            if ($relation) {
                $this->$method($filter, $query, $relation, $boolean);
            } else {
                $this->$method($filter, $query, $boolean);
            }
//            $relation ? $this->$method($filter, $query, $relation) : $this->$method($filter, $query);
        }
    }

    /**
     * Aplica igualdad (`=`) o comparación por fecha exacta (`whereDate`) si la columna es de fecha.
     *
     * @param array{column: string, query_1: mixed} $f Filtro con valor en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function equalTo(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        if (in_array($f['column'], $this->getDateColumns())) {
            try {
                return $q->whereDate($f['column'], '=', Carbon::parse($f['query_1'])->format('Y-m-d'), $boolean);
            } catch (\Exception $e) {

            }
        }
        return $q->where($f['column'], '=', $f['query_1'], $boolean);
    }

    /**
     * Aplica desigualdad (`!=`) o comparación por fecha distinta (`whereDate`) si la columna es de fecha.
     *
     * @param array{column: string, query_1: mixed} $f Filtro con valor en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function notEqualTo(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        if (in_array($f['column'], $this->getDateColumns())) {
            try {
                return $q->whereDate($f['column'], '!=', Carbon::parse($f['query_1'])->format('Y-m-d'), $boolean);
            } catch (\Exception $e) {
                // Fall back to regular comparison if date parsing fails
            }
        }
        return $q->where($f['column'], '!=', $f['query_1'], $boolean);
    }

    /**
     * Aplica comparación menor que (`<`), ajustando al inicio del día si es columna de fecha.
     *
     * @param array{column: string, query_1: mixed} $f Filtro con valor o fecha en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function lessThan(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        if (in_array($f['column'], $this->getDateColumns())) {
            try {
                $date = Carbon::parse($f['query_1'])->startOfDay();
                return $q->where($f['column'], '<', $date, $boolean);
            } catch (\Exception $e) {
                // Fall back to regular comparison if date parsing fails
            }
        }

        return $q->where($f['column'], '<', $f['query_1'], $boolean);
    }

    /**
     * Aplica comparación mayor que (`>`), ajustando al final del día si es columna de fecha.
     *
     * @param array{column: string, query_1: mixed} $f Filtro con valor o fecha en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function greaterThan(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        if (in_array($f['column'], $this->getDateColumns())) {
            try {
                $date = Carbon::parse($f['query_1'])->endOfDay();
                return $q->where($f['column'], '>', $date, $boolean);
            } catch (\Exception $e) {
                // Fall back to regular comparison if date parsing fails
            }
        }
        return $q->where($f['column'], '>', $f['query_1'], $boolean);
    }

    /**
     * Aplica un filtro de rango inclusivo (`whereBetween`), expandiendo a inicio/fin de día en columnas de fecha.
     *
     * @param array{column: string, query_1: mixed, query_2: mixed} $f Filtro con límites inferior (`query_1`) y superior (`query_2`).
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function between(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        //  Verificando si es una columna tipo fecha
        if (in_array($f['column'], $this->getDateColumns())) {
            try {
                $startDate = Carbon::parse($f['query_1'])->startOfDay();
                $endDate = Carbon::parse($f['query_2'])->endOfDay();

                return $q->whereBetween($f['column'], [$startDate, $endDate], $boolean);
            } catch (\Exception $e) {
                return $q->whereBetween($f['column'], [$f['query_1'], $f['query_2']], $boolean);
            }
        }
        return $q->whereBetween($f['column'], [$f['query_1'], $f['query_2']], $boolean);
    }

    /**
     * Aplica exclusión de rango (`whereNotBetween`) entre `query_1` y `query_2`.
     *
     * @param array{column: string, query_1: mixed, query_2: mixed} $f Filtro con límites inferior y superior.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function notBetween(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        return $q->whereNotBetween($f['column'], [$f['query_1'], $f['query_2']], $boolean);
    }

    /**
     * Filtra registros que contengan `query_1` en cualquier posición usando `ILIKE` (insensible a mayúsculas).
     *
     * @param array{column: string, query_1: string} $f Filtro con subcadena en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function contains(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        return $q->where($f['column'], 'ILIKE', '%' . $f['query_1'] . '%', $boolean);
    }

    /**
     * Filtra registros que comiencen con `query_1` usando `ILIKE` (insensible a mayúsculas).
     *
     * @param array{column: string, query_1: string} $f Filtro con prefijo en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function startsWith(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        return $q->where($f['column'], 'ILIKE', $f['query_1'] . '%', $boolean);
    }

    /**
     * Filtra registros que terminen con `query_1` usando `ILIKE` (insensible a mayúsculas).
     *
     * @param array{column: string, query_1: string} $f Filtro con sufijo en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function endsWith(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        return $q->where($f['column'], 'ILIKE', '%' . $f['query_1'], $boolean);
    }

    /**
     * Filtra registros cuya fecha se encuentre entre un período pasado relativo (`query_1` unidades en `query_2`) y ahora.
     *
     * @param array{column: string, query_1: int|string, query_2?: string} $f Cantidad (`query_1`) y unidad (`query_2`: `hours`, `days`, `months`, `years`).
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function inThePast(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        $end = Carbon::now();
        $begin = match ($f['query_2']) {
            'hours' => Carbon::now()->subHours($f['query_1']),
            'days' => Carbon::now()->subDays($f['query_1'])->startOfDay(),
            'months' => Carbon::now()->subMonths($f['query_1'])->startOfDay(),
            'years' => Carbon::now()->subYears($f['query_1'])->startOfDay(),
            default => Carbon::now()->subDays($f['query_1'])->startOfDay(),
        };

        return $q->whereBetween($f['column'], [$begin, $end], $boolean);
    }

    /**
     * Filtra registros cuya fecha se encuentre entre ahora y un período futuro relativo (`query_1` unidades en `query_2`).
     *
     * @param array{column: string, query_1: int|string, query_2?: string} $f Cantidad (`query_1`) y unidad (`query_2`: `hours`, `days`, `months`, `years`).
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function inTheNext(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        $begin = Carbon::now();
        $end = match ($f['query_2']) {
            'hours' => Carbon::now()->addHours($f['query_1']),
            'days' => Carbon::now()->addDays($f['query_1'])->endOfDay(),
            'months' => Carbon::now()->addMonths($f['query_1'])->endOfDay(),
            'years' => Carbon::now()->addYears($f['query_1'])->endOfDay(),
            default => Carbon::now()->addDays($f['query_1'])->endOfDay(),
        };
        return $q->whereBetween($f['column'], [$begin, $end], $boolean);
    }

    /**
     * Filtra registros dentro de un período calendario predefinido indicado en `query_1`
     * (`today`, `yesterday`, `tomorrow`, `last_month`, `this_month`, `next_month`, `last_year`, `this_year`, `next_year`).
     *
     * @param array{column: string, query_1: string} $f Filtro con clave de período en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function inThePeriod(array $f, Builder $q, string $boolean = 'and'): Builder
    {
        [$begin, $end] = match ($f['query_1']) { // ✅ Cambiado de query_2 a query_1
            'today' => [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()],
            'yesterday' => [Carbon::now()->subDay()->startOfDay(), Carbon::now()->subDay()->endOfDay()],
            'tomorrow' => [Carbon::now()->addDay()->startOfDay(), Carbon::now()->addDay()->endOfDay()],
            'last_month' => [Carbon::now()->subMonth()->startOfMonth(), Carbon::now()->subMonth()->endOfMonth()],
            'this_month' => [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()],
            'next_month' => [Carbon::now()->addMonth()->startOfMonth(), Carbon::now()->addMonth()->endOfMonth()],
            'last_year' => [Carbon::now()->subYear()->startOfYear(), Carbon::now()->subYear()->endOfYear()],
            'this_year' => [Carbon::now()->startOfYear(), Carbon::now()->endOfYear()],
            'next_year' => [Carbon::now()->addYear()->startOfYear(), Carbon::now()->addYear()->endOfYear()],
            default => [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()]
        };
        return $q->whereBetween($f['column'], [$begin, $end], $boolean);
    }

    /**
     * Filtra registros cuya relación tenga una cantidad igual a `query_1`.
     *
     * @param array{query_1: int|string} $f Filtro con cantidad esperada en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $relation Nombre de la relación a evaluar.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function equalToCount(array $f, Builder $q, string $relation, string $boolean = 'and'): Builder
    {
        $method = $boolean === 'and' ? 'has' : 'orHas';
        return $q->$method($relation, '=', $f['query_1']);
    }

    /**
     * Filtra registros cuya relación tenga una cantidad distinta de `query_1`.
     *
     * @param array{query_1: int|string} $f Filtro con cantidad en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $relation Nombre de la relación a evaluar.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function notEqualToCount(array $f, Builder $q, string $relation, string $boolean = 'and'): Builder
    {
        $method = $boolean === 'and' ? 'has' : 'orHas';
        return $q->$method($relation, '!=', $f['query_1']);
    }

    /**
     * Filtra registros cuya relación tenga una cantidad menor que `query_1`.
     *
     * @param array{query_1: int|string} $f Filtro con cantidad límite en `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $relation Nombre de la relación a evaluar.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function lessThanCount(array $f, Builder $q, string $relation, string $boolean = 'and'): Builder
    {
        $method = $boolean === 'and' ? 'has' : 'orHas';
        return $q->$method($relation, '<', $f['query_1']);
    }

    /**
     * Filtra registros cuya relación tenga una cantidad mayor que `query_1`.
     *
     * @param array{query_1: int|string} $f Filtro rápido por conteo mayor a `query_1`.
     * @param Builder $q Constructor de consulta Eloquent.
     * @param string $relation Nombre de la relación a evaluar.
     * @param string $boolean Conector lógico (`'and'` u `'or'`).
     *
     * @return Builder
     */
    public function greaterThanCount(array $f, Builder $q, string $relation, string $boolean = 'and'): Builder
    {
        $method = $boolean === 'and' ? 'has' : 'orHas';
        return $q->$method($relation, '>', $f['query_1']);
    }

    /**
     * Devuelve los nombres de columnas tratadas como fechas para ajustes de rango o día.
     *
     * @return array<int, string> Lista de columnas de fecha soportadas.
     */
    private function getDateColumns(): array
    {
        return [
            'closed_at',
            'creation_date',
            'created_at',
            'updated_at',
            'due_date',
            'generation_datetime'
        ];
    }
}
