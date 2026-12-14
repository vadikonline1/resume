<?php

namespace App\Enums;

enum SkillLevel: string
{
    case Basic = 'basic';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case Expert = 'expert';

    public function label(): string
    {
        return match ($this) {
            self::Basic => __('Basic'),
            self::Intermediate => __('Intermediate'),
            self::Advanced => __('Advanced'),
            self::Expert => __('Expert'),
        };
    }
}
