<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class SqlLike
{
    /**
     * Escape LIKE wildcard characters using '!' as the escape character.
     */
    public static function escape(string $value): string
    {
        return strtr($value, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_',
        ]);
    }

    /**
     * Build a safe contains pattern for LIKE ... ESCAPE '!'.
     */
    public static function containsPattern(string $value): string
    {
        return '%'.self::escape($value).'%';
    }

    /**
     * Apply a wildcard-safe LIKE condition on one or more literal column names.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<literal-string>  $columns
     */
    public static function whereAnyContains(Builder $query, array $columns, string $term): void
    {
        $pattern = self::containsPattern($term);

        $query->where(function (Builder $builder) use ($columns, $pattern): void {
            foreach ($columns as $index => $column) {
                $sql = $column." LIKE ? ESCAPE '!'";

                if ($index === 0) {
                    $builder->whereRaw($sql, [$pattern]);
                } else {
                    $builder->orWhereRaw($sql, [$pattern]);
                }
            }
        });
    }
}
