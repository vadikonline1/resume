<?php

namespace App\Enums;

enum UserRole: string
{
    case Person = 'person';
    case Company = 'company';
    case Admin = 'admin';

    /**
     * Eticheta afișată în interfață (tradusă în limba curentă).
     */
    public function label(): string
    {
        return match ($this) {
            self::Person => __('Person'),
            self::Company => __('Company'),
            self::Admin => __('Administrator'),
        };
    }

    /**
     * Rolurile pe care și le poate alege un vizitator la înregistrare.
     *
     * @return list<self>
     */
    public static function registrable(): array
    {
        return [self::Person, self::Company];
    }
}
