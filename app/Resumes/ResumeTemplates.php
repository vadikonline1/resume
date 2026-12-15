<?php

namespace App\Resumes;

/**
 * Registrul șabloanelor CV din config/resume_templates.php.
 */
class ResumeTemplates
{
    /**
     * @return array<string, array{name: string, description: string, preview: string, colors: list<string>, page_band?: array{side: string, width_mm: int|float, color?: string}, page_header?: array{height_mm: int|float, color?: string}}>
     */
    public static function all(): array
    {
        /** @var array<string, array{name: string, description: string, preview: string, colors: list<string>, page_band?: array{side: string, width_mm: int|float, color?: string}, page_header?: array{height_mm: int|float, color?: string}}> $templates */
        $templates = config('resume_templates.templates', []);

        return $templates;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(static::all());
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && array_key_exists($key, static::all());
    }

    public static function default(): string
    {
        $default = (string) config('resume_templates.default', 'europass');

        return static::exists($default) ? $default : (static::keys()[0] ?? 'europass');
    }

    /**
     * Cheia validă: cea cerută sau șablonul implicit (ex. un șablon scos din config).
     */
    public static function resolve(?string $key): string
    {
        return static::exists($key) ? (string) $key : static::default();
    }

    /**
     * @return list<string>
     */
    public static function colors(string $key): array
    {
        return static::all()[$key]['colors'] ?? [];
    }

    /**
     * Culoarea de accent folosită: cea aleasă, dacă e permisă de șablon, altfel prima din listă.
     */
    public static function color(string $key, ?string $color): ?string
    {
        $colors = static::colors($key);

        if ($colors === []) {
            return null;
        }

        return in_array($color, $colors, true) ? $color : $colors[0];
    }

    /**
     * Banda colorată repetată pe fiecare pagină a PDF-ului (ex. bara laterală din „Modern”).
     * „color” (opțional) fixează culoarea; lipsind, se folosește culoarea de accent.
     *
     * @return array{side: string, width_mm: int|float, color?: string}|null
     */
    public static function pageBand(string $key): ?array
    {
        return static::all()[$key]['page_band'] ?? null;
    }

    /**
     * Antetul colorat de pe prima pagină a PDF-ului (ex. banda de sus a șablonului „Navy”).
     * „height_mm” e înălțimea de la marginea de sus a paginii, „color” (opțional) fixează culoarea, altfel accentul.
     *
     * @return array{height_mm: int|float, color?: string}|null
     */
    public static function pageHeader(string $key): ?array
    {
        return static::all()[$key]['page_header'] ?? null;
    }
}
