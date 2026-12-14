<?php

namespace App\Enums;

enum EmploymentType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contract = 'contract';
    case Internship = 'internship';
    case Temporary = 'temporary';

    public function label(): string
    {
        return match ($this) {
            self::FullTime => __('Full-time'),
            self::PartTime => __('Part-time'),
            self::Contract => __('Contract'),
            self::Internship => __('Internship'),
            self::Temporary => __('Temporary'),
        };
    }

    /**
     * Valoarea din vocabularul schema.org (JobPosting.employmentType).
     */
    public function schemaOrg(): string
    {
        return match ($this) {
            self::FullTime => 'FULL_TIME',
            self::PartTime => 'PART_TIME',
            self::Contract => 'CONTRACTOR',
            self::Internship => 'INTERN',
            self::Temporary => 'TEMPORARY',
        };
    }
}
