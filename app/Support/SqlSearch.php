<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class SqlSearch
{
    public static function pattern(string $term): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        return "%{$escaped}%";
    }

    public static function applyLike(EloquentBuilder|QueryBuilder $query, string $column, string $term): EloquentBuilder|QueryBuilder
    {
        $wrapped = $query->getGrammar()->wrap($column);

        return $query->whereRaw("{$wrapped} LIKE ? ESCAPE '!'", [self::pattern($term)]);
    }

    public static function applyOrLike(EloquentBuilder|QueryBuilder $query, string $column, string $term): EloquentBuilder|QueryBuilder
    {
        $wrapped = $query->getGrammar()->wrap($column);

        return $query->orWhereRaw("{$wrapped} LIKE ? ESCAPE '!'", [self::pattern($term)]);
    }
}
