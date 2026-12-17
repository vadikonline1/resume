<?php

namespace App\Models;

use App\Enums\RecruiterContactChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Pagina publică a recrutorului: nume (din cont), titlu, descriere și canalele de contact.
 *
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string|null $headline
 * @property string|null $bio
 * @property array<int, array<string, mixed>>|null $contacts
 * @property bool $is_active
 */
#[Fillable(['user_id', 'slug', 'headline', 'bio', 'contacts', 'is_active'])]
class RecruiterProfile extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contacts' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Canalele valide, cu linkul lor (dacă există un link sigur).
     *
     * @return list<array{channel: RecruiterContactChannel, value: string, href: ?string}>
     */
    public function contactLinks(): array
    {
        $links = [];

        foreach ($this->contacts ?? [] as $item) {
            $channel = RecruiterContactChannel::tryFrom((string) ($item['channel'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));

            if ($channel === null || $value === '') {
                continue;
            }

            $links[] = ['channel' => $channel, 'value' => $value, 'href' => $channel->href($value)];
        }

        return $links;
    }

    /**
     * Slug unic pentru pagina publică, derivat din numele recrutorului.
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'recrutor', 60, '');
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
