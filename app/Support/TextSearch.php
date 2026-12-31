<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Căutare „conține” la fel pe PostgreSQL, MySQL și SQLite: fără să conteze literele mari și diacriticele românești
 * („chisinau” găsește „Chișinău”). Merge și pe coloanele JSON cu traduceri, citite ca text.
 */
class TextSearch
{
    public const FOLD = [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        'Ă' => 'a', 'Â' => 'a', 'Î' => 'i', 'Ș' => 's', 'Ş' => 's', 'Ț' => 't', 'Ţ' => 't',
    ];

    /**
     * Rândurile în care cel puțin una dintre coloane conține textul. Numele coloanelor vin doar din cod.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, array $columns, string $term): Builder
    {
        // Caracterele speciale din LIKE devin „orice caracter”, ca să nu difere regulile de escape între baze de date.
        $pattern = '%'.str_replace(['%', '\\'], '_', self::fold($term)).'%';

        return $query->where(function (Builder $query) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $query->orWhere(new FoldedColumn($column), 'like', $pattern);
            }
        });
    }

    public static function fold(string $value): string
    {
        return Str::lower(strtr(trim($value), self::FOLD));
    }
}
