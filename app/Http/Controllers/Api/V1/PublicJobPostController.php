<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\Api\PublicJobPostResource;
use App\Models\JobPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Anunțurile publicate, fără token (docs/PLAN.md §4). Doar anunțurile care apar și pe site.
 */
class PublicJobPostController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'location' => ['nullable', 'string', 'max:150'],
            'remote' => ['nullable', Rule::enum(JobRemote::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('api.max_per_page')],
        ]);

        $jobs = JobPost::query()
            ->listed()
            ->with('company')
            ->filter(array_intersect_key($filters, array_flip(['location', 'remote', 'employment_type'])))
            ->latest('published_at')
            ->paginate((int) ($filters['per_page'] ?? config('api.per_page')));

        return PublicJobPostResource::collection($jobs);
    }
}
