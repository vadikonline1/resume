<?php

namespace App\Enums;

/**
 * Regimul de lucru dorit de candidat.
 */
enum WorkMode: string
{
    case Office = 'office';
    case Hybrid = 'hybrid';
    case Remote = 'remote';

    public function label(): string
    {
        return match ($this) {
            self::Office => __('At the office'),
            self::Hybrid => __('Hybrid'),
            self::Remote => __('Remote'),
        };
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    public static function sort(array $values): array
    {
        return array_values(array_intersect(array_map(fn (self $mode) => $mode->value, self::cases()), $values));
    }
}
