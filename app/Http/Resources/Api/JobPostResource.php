<?php

namespace App\Http\Resources\Api;

use App\Models\JobPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Anunțul văzut de compania proprietară (docs/PLAN.md §4): include statusul și motivul de moderare.
 *
 * @mixin JobPost
 */
class JobPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'status' => $this->status->value,
            'title' => $this->translations('title'),
            'description' => $this->translations('description'),
            'location' => $this->location,
            'remote' => $this->remote->value,
            'employment_type' => $this->employment_type?->value,
            'salary' => $this->salary(),
            'apply_url' => $this->apply_url,
            'apply_email' => $this->apply_email,
            'moderation_note' => $this->moderation_note,
            'published_at' => $this->published_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'source' => $this->source,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Traducerile completate, pe limbă (ro, ru, en).
     *
     * @return array<string, string>
     */
    protected function translations(string $field): array
    {
        return array_filter($this->getTranslations($field), fn (?string $text) => filled($text));
    }

    /**
     * @return array{min: int|null, max: int|null, currency: string|null}|null
     */
    protected function salary(): ?array
    {
        if ($this->salary_min === null && $this->salary_max === null) {
            return null;
        }

        return [
            'min' => $this->salary_min,
            'max' => $this->salary_max,
            'currency' => $this->currency,
        ];
    }
}
