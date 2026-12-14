<?php

namespace App\Enums;

enum JobRemote: string
{
    case Onsite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';

    public function label(): string
    {
        return match ($this) {
            self::Onsite => __('On site'),
            self::Hybrid => __('Hybrid'),
            self::Remote => __('Remote'),
        };
    }
}
