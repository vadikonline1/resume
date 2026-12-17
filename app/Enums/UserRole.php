<?php

namespace App\Enums;

enum UserRole: string
{
    case Person = 'person';
    case Company = 'company';
    case Recruiter = 'recruiter';
    case Admin = 'admin';

    /**
     * Eticheta afișată în interfață (tradusă în limba curentă).
     */
    public function label(): string
    {
        return match ($this) {
            self::Person => __('Person'),
            self::Company => __('Company'),
            self::Recruiter => __('Recruiter'),
            self::Admin => __('Administrator'),
        };
    }

    /**
     * Textul insignei (ecusonului) afișate lângă numele utilizatorului.
     */
    public function badgeLabel(): string
    {
        return match ($this) {
            self::Person => __('Candidate'),
            self::Company => __('Company'),
            self::Recruiter => __('Recruiter'),
            self::Admin => __('Administrator'),
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Person => 'zinc',
            self::Company => 'blue',
            self::Recruiter => 'emerald',
            self::Admin => 'red',
        };
    }

    public function badgeIcon(): string
    {
        return match ($this) {
            self::Person => 'user',
            self::Company => 'building-office-2',
            self::Recruiter => 'identification',
            self::Admin => 'shield-check',
        };
    }

    /**
     * Rolurile pe care și le poate alege un vizitator la înregistrare.
     * Recrutorul nu se alege singur: îl numește administratorul (insigna nu poate fi revendicată).
     *
     * @return list<self>
     */
    public static function registrable(): array
    {
        return [self::Person, self::Company];
    }
}
