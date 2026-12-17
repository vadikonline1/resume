<?php

namespace App\Enums;

/**
 * Domeniul unui anunț sau al unui CV. Categoria alege topicul din grupul Telegram
 * în care se publică (tabelul telegram_topics); fără mapare se folosește topicul implicit.
 */
enum PostCategory: string
{
    case IT = 'it';
    case Sales = 'sales';
    case Marketing = 'marketing';
    case Finance = 'finance';
    case HumanResources = 'hr';
    case Design = 'design';
    case Operations = 'operations';
    case Healthcare = 'healthcare';
    case Education = 'education';
    case Hospitality = 'hospitality';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IT => __('IT and telecom'),
            self::Sales => __('Sales'),
            self::Marketing => __('Marketing and PR'),
            self::Finance => __('Finance and accounting'),
            self::HumanResources => __('Human resources'),
            self::Design => __('Design and creative'),
            self::Operations => __('Production, logistics, construction'),
            self::Healthcare => __('Healthcare'),
            self::Education => __('Education'),
            self::Hospitality => __('Hospitality and services'),
            self::Other => __('Other fields'),
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $category) => $category->value, self::cases());
    }
}
