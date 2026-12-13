<?php

namespace App\Enums;

enum CompanySize: string
{
    case Micro = '1-9';
    case Small = '10-49';
    case Medium = '50-249';
    case Large = '250+';

    public function label(): string
    {
        return __(':range employees', ['range' => $this->value]);
    }
}
