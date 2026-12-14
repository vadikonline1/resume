<?php

namespace App\Support;

use Dotenv\Dotenv;
use Illuminate\Support\Env;
use RuntimeException;
use Throwable;

/**
 * Fișierul de secrete gestionat din /admin/settings (implicit ./secrets/resume.env).
 *
 * Reguli:
 * - o valoare care există deja în mediu (variabile de mediu, .env, docker-compose) sau în fișier
 *   este blocată și mascată în interfață: se schimbă doar din fișier/mediu;
 * - doar valorile lipsă sau goale pot fi completate din interfață, iar apoi sunt scrise în fișier;
 * - fișierul nu suprascrie niciodată o valoare nevidă venită din mediu.
 */
class SecretsEnvironment
{
    /** Chei pe care interfața nu le poate adăuga niciodată (infrastructură, criptare). */
    public const DENIED_PATTERNS = ['APP_KEY', 'APP_ENV', 'APP_DEBUG', 'DB_*', 'ADMIN_*', 'SECRETS_*', 'REDIS_*', 'SESSION_*', 'CACHE_*', 'QUEUE_*'];

    /** @var array<string, true> cheile aplicate din fișier la pornire */
    private static array $loadedFromFile = [];

    public static function path(): string
    {
        $configured = self::currentValue('SECRETS_ENV_FILE');

        if ($configured !== null) {
            return str_starts_with($configured, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $configured) === 1
                ? $configured
                : base_path($configured);
        }

        return base_path('secrets/resume.env');
    }

    /**
     * Citește fișierul și completează doar variabilele lipsă sau goale din mediu.
     * Se apelează după încărcarea .env (bootstrap/app.php).
     */
    public static function load(): void
    {
        self::$loadedFromFile = [];

        foreach (self::readFile() as $key => $value) {
            if ($value === '' || self::currentValue($key) !== null) {
                continue;
            }

            self::put($key, $value);
            self::$loadedFromFile[$key] = true;
        }
    }

    /**
     * @return array<string, string>
     */
    public static function readFile(): array
    {
        $path = self::path();

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        try {
            /** @var array<string, string|null> $values */
            $values = Dotenv::parse((string) file_get_contents($path));
        } catch (Throwable) {
            return [];
        }

        return array_map(fn ($value) => (string) $value, $values);
    }

    /**
     * Valoarea efectivă (null dacă lipsește sau e goală).
     */
    public static function currentValue(string $key): ?string
    {
        $value = Env::get($key);

        if ($value === null || $value === false) {
            return null;
        }

        $value = $value === true ? 'true' : (is_scalar($value) ? (string) $value : '');

        return trim($value) === '' ? null : $value;
    }

    /**
     * De unde vine valoarea: 'file', 'environment' sau null (lipsește, se poate completa din UI).
     */
    public static function source(string $key): ?string
    {
        if (isset(self::$loadedFromFile[$key])) {
            return 'file';
        }

        if (self::currentValue($key) !== null) {
            return array_key_exists($key, self::readFile()) && self::readFile()[$key] === self::currentValue($key)
                ? 'file'
                : 'environment';
        }

        return null;
    }

    public static function isLocked(string $key): bool
    {
        return self::source($key) !== null;
    }

    public static function isValidKey(string $key): bool
    {
        return preg_match('/^[A-Z][A-Z0-9_]{1,63}$/', $key) === 1;
    }

    public static function isDenied(string $key): bool
    {
        foreach (self::DENIED_PATTERNS as $pattern) {
            if (fnmatch($pattern, $key)) {
                return true;
            }
        }

        return false;
    }

    public static function isWritable(): bool
    {
        $path = self::path();
        $dir = dirname($path);

        return is_file($path) ? is_writable($path) : (is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir)));
    }

    /**
     * Scrie în fișier valorile noi. Refuză cheile blocate (deja prezente) sau interzise.
     *
     * @param  array<string, string>  $values
     */
    public static function write(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! self::isValidKey($key) || self::isDenied($key)) {
                throw new RuntimeException("Cheia {$key} nu poate fi setată din interfață.");
            }

            if (self::isLocked($key)) {
                throw new RuntimeException("Cheia {$key} are deja o valoare și este blocată.");
            }

            if (preg_match('/[\r\n\0]/', $value) === 1) {
                throw new RuntimeException("Valoarea pentru {$key} nu poate conține linii noi.");
            }
        }

        $path = self::path();
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Nu pot crea folderul {$dir}.");
        }

        $lines = is_file($path) ? preg_split('/\r\n|\n|\r/', (string) file_get_contents($path)) : [];
        $lines = $lines === false ? [] : $lines;

        if ($lines === [] || $lines === ['']) {
            $lines = [
                '# Secrete și setări completate din /admin/settings.',
                '# O valoare prezentă aici sau în mediu este blocată în interfață; schimbați-o direct în acest fișier.',
            ];
        }

        foreach ($values as $key => $value) {
            $line = $key.'='.self::quote($value);
            $replaced = false;

            foreach ($lines as $i => $existing) {
                if (preg_match('/^\s*(export\s+)?'.preg_quote($key, '/').'\s*=/', $existing) === 1) {
                    $lines[$i] = $line;
                    $replaced = true;
                }
            }

            if (! $replaced) {
                $lines[] = $line;
            }
        }

        $content = rtrim(implode("\n", $lines), "\n")."\n";
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new RuntimeException("Nu pot scrie în {$dir}. Verificați permisiunile folderului.");
        }

        @chmod($tmp, 0600);

        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Nu pot înlocui fișierul {$path}.");
        }

        foreach ($values as $key => $value) {
            self::put($key, $value);
            self::$loadedFromFile[$key] = true;
        }
    }

    /**
     * Mască fixă: nu dezvăluie nici lungimea, nici caractere din valoare.
     */
    public static function mask(): string
    {
        return str_repeat('•', 10);
    }

    private static function quote(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }

    /**
     * Doar $_ENV/$_SERVER (nu putenv): în PHP-FPM ele se refac la fiecare cerere,
     * deci o modificare manuală a fișierului se vede imediat.
     */
    private static function put(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
