<?php

namespace App\Enums;

enum JobStatus: string
{
    /** Ciornă: vizibilă doar companiei. */
    case Draft = 'draft';

    /** Publicat: apare pe paginile publice până la expirare. */
    case Published = 'published';

    /** Închis manual sau expirat: nu mai apare public. */
    case Closed = 'closed';

    /** Respins de moderator (cu motiv): nu apare public, nu poate fi republicat fără restabilire. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Published'),
            self::Closed => __('Closed'),
            self::Rejected => __('Rejected'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Published => 'green',
            self::Closed => 'amber',
            self::Rejected => 'red',
        };
    }
}
