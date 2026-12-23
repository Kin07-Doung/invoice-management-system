<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Orders a list query by the `sort` / `dir` query parameters a table header sends.
     *
     * Only columns in $sortable are accepted (anything else falls back to the default order),
     * so a request can never sort on an arbitrary column. `id` is added as a tie-breaker so
     * rows with equal values keep a stable order across pages.
     *
     * @param  array<string, string>  $sortable  Request key => database column.
     */
    protected function applySort(
        Builder $query,
        Request $request,
        array $sortable,
        string $defaultColumn = 'id',
        string $defaultDirection = 'desc',
    ): Builder {
        $sortKey = (string) $request->query('sort', '');
        $direction = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if (! array_key_exists($sortKey, $sortable)) {
            return $query->orderBy($defaultColumn, $defaultDirection)->orderBy('id', $defaultDirection);
        }

        return $query->orderBy($sortable[$sortKey], $direction)->orderBy('id', $direction);
    }
}
