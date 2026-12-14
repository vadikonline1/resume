<?php

namespace App\Http\Resources\Api;

use App\Models\JobPost;
use Illuminate\Http\Request;

/**
 * Anunțul public (fără token): fără status, ID extern și motiv de moderare.
 *
 * @mixin JobPost
 */
class PublicJobPostResource extends JobPostResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->translations('title'),
            'description' => $this->translations('description'),
            'location' => $this->location,
            'remote' => $this->remote->value,
            'employment_type' => $this->employment_type?->value,
            'salary' => $this->salary(),
            'apply_url' => $this->apply_url,
            'apply_email' => $this->apply_email,
            'published_at' => $this->published_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'url' => route('jobs.show', ['locale' => config('app.default_locale'), 'job' => $this->id]),
            'company' => [
                'name' => $this->company->name,
                'slug' => $this->company->slug,
                'verified' => $this->company->isVerified(),
            ],
        ];
    }
}
