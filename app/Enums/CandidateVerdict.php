<?php

namespace App\Enums;

/**
 * Verdictul AI pe o candidatură: recomandare, nu decizie (docs/PLAN.md §13A).
 */
enum CandidateVerdict: string
{
    case Fit = 'fit';

    case Review = 'review';

    case Mismatch = 'mismatch';

    public function label(): string
    {
        return match ($this) {
            self::Fit => __('Potrivit'),
            self::Review => __('De verificat'),
            self::Mismatch => __('Nepotrivit'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Fit => 'green',
            self::Review => 'amber',
            self::Mismatch => 'red',
        };
    }
}
