<?php

namespace App\Enums;

/**
 * Rețelele sociale și profilurile din antetul CV-ului. Pentru cele cu adresă cunoscută
 * persoana poate scrie doar numele de utilizator; linkul complet se formează automat.
 */
enum SocialNetwork: string
{
    case LinkedIn = 'linkedin';
    case GitHub = 'github';
    case GitLab = 'gitlab';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case X = 'x';
    case Telegram = 'telegram';
    case YouTube = 'youtube';
    case TikTok = 'tiktok';
    case Behance = 'behance';
    case Dribbble = 'dribbble';
    case StackOverflow = 'stackoverflow';
    case Medium = 'medium';
    case Website = 'website';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LinkedIn => 'LinkedIn',
            self::GitHub => 'GitHub',
            self::GitLab => 'GitLab',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::X => 'X (Twitter)',
            self::Telegram => 'Telegram',
            self::YouTube => 'YouTube',
            self::TikTok => 'TikTok',
            self::Behance => 'Behance',
            self::Dribbble => 'Dribbble',
            self::StackOverflow => 'Stack Overflow',
            self::Medium => 'Medium',
            self::Website => __('Website'),
            self::Other => __('Other'),
        };
    }

    /**
     * Adresa de bază pentru un nume de utilizator (null = se cere linkul complet).
     */
    public function profileBase(): ?string
    {
        return match ($this) {
            self::LinkedIn => 'https://www.linkedin.com/in/',
            self::GitHub => 'https://github.com/',
            self::GitLab => 'https://gitlab.com/',
            self::Facebook => 'https://www.facebook.com/',
            self::Instagram => 'https://www.instagram.com/',
            self::X => 'https://x.com/',
            self::Telegram => 'https://t.me/',
            self::YouTube => 'https://www.youtube.com/@',
            self::TikTok => 'https://www.tiktok.com/@',
            self::Behance => 'https://www.behance.net/',
            self::Dribbble => 'https://dribbble.com/',
            self::Medium => 'https://medium.com/@',
            default => null,
        };
    }

    /**
     * Linkul complet din ce a scris persoana: URL (cu sau fără https://) sau nume de utilizator.
     */
    public function normalize(string $value): string
    {
        $value = trim($value);

        if ($value === '' || preg_match('#^https?://#i', $value)) {
            return $value;
        }

        $base = $this->profileBase();
        $handle = ltrim($value, '@');

        if ($base !== null && preg_match('/^[\p{L}\d._\-]{1,100}$/u', $handle)) {
            return $base.$handle;
        }

        // „linkedin.com/in/x”, „www.site.md” -> https://...
        return preg_match('/^[\w.-]+\.[a-z]{2,}(\/\S*)?$/i', $value) ? 'https://'.$value : $value;
    }

    /**
     * Rețeaua după adresă (pentru linkurile vechi, salvate fără tip).
     */
    public static function guess(string $url): self
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = (string) preg_replace('/^(www|m)\./', '', $host);

        return match (true) {
            $host === '' => self::Other,
            str_ends_with($host, 'linkedin.com') => self::LinkedIn,
            $host === 'github.com' => self::GitHub,
            $host === 'gitlab.com' => self::GitLab,
            in_array($host, ['facebook.com', 'fb.com'], true) => self::Facebook,
            $host === 'instagram.com' => self::Instagram,
            in_array($host, ['x.com', 'twitter.com'], true) => self::X,
            in_array($host, ['t.me', 'telegram.me'], true) => self::Telegram,
            in_array($host, ['youtube.com', 'youtu.be'], true) => self::YouTube,
            $host === 'tiktok.com' => self::TikTok,
            $host === 'behance.net' => self::Behance,
            $host === 'dribbble.com' => self::Dribbble,
            str_ends_with($host, 'stackoverflow.com') => self::StackOverflow,
            str_ends_with($host, 'medium.com') => self::Medium,
            default => self::Website,
        };
    }
}
