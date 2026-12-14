<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Jobs\SaveApiJobPost;
use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\StoreJobPostRequest;
use App\Http\Requests\Api\UpdateJobPostRequest;
use App\Http\Requests\Api\UpsertJobPostRequest;
use App\Http\Resources\Api\JobPostResource;
use App\Models\JobPost;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Anunțurile companiei tokenului (docs/PLAN.md §4). Toate interogările sunt limitate la compania tokenului;
 * un ID din altă companie răspunde 404.
 */
class JobPostController extends ApiController
{
    public function __construct(private readonly SaveApiJobPost $jobs) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_column(JobStatus::cases(), 'value'))],
            'remote' => ['nullable', Rule::enum(JobRemote::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'location' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('api.max_per_page')],
        ]);

        $jobs = JobPost::query()
            ->where('company_id', $this->company($request)->id)
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->filter(array_intersect_key($filters, array_flip(['location', 'remote', 'employment_type'])))
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? config('api.per_page')));

        return JobPostResource::collection($jobs);
    }

    public function store(StoreJobPostRequest $request): JsonResponse
    {
        $this->authorize('create', JobPost::class);

        $data = $request->validated();
        $status = JobStatus::tryFrom((string) ($data['status'] ?? JobStatus::Draft->value)) ?? JobStatus::Draft;
        unset($data['status']);

        $job = $this->jobs->create($this->company($request), $request->user(), $data, $data['external_id'] ?? null);
        $job = $this->applyStatus($job, $status);

        return (new JobPostResource($job))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $job): JobPostResource
    {
        $job = $this->findJob($request, $job);
        $this->authorize('view', $job);

        return new JobPostResource($job);
    }

    public function update(UpdateJobPostRequest $request, int $job): JobPostResource
    {
        $job = $this->findJob($request, $job);
        $this->authorize('update', $job);

        $data = $request->validated();
        $status = isset($data['status']) ? JobStatus::from($data['status']) : null;
        unset($data['status']);

        $job = $this->jobs->update($job, $data);

        if ($status !== null) {
            $job = $this->applyStatus($job, $status);
        }

        return new JobPostResource($job);
    }

    /**
     * PUT /jobs/by-external/{externalId}: creează sau înlocuiește anunțul cu acest ID extern.
     * Idempotent: a doua cerere identică nu creează nimic nou și nu schimbă termenul de publicare.
     */
    public function upsert(UpsertJobPostRequest $request, string $externalId): JsonResponse
    {
        $company = $this->company($request);
        $data = $request->validated();
        $status = isset($data['status']) ? JobStatus::from($data['status']) : null;
        unset($data['status']);

        $job = JobPost::withTrashed()
            ->where('company_id', $company->id)
            ->where('external_id', $externalId)
            ->first();

        if ($job === null) {
            $this->authorize('create', JobPost::class);

            $job = $this->jobs->create($company, $request->user(), $data, $externalId);
            $job = $this->applyStatus($job, $status ?? JobStatus::Draft);

            return (new JobPostResource($job))->response()->setStatusCode(201);
        }

        $this->authorize('update', $job);

        if ($job->trashed()) {
            $job->restore();
        }

        $job = $this->jobs->replace($job, $data);

        if ($status !== null) {
            $job = $this->applyStatus($job, $status);
        }

        return (new JobPostResource($job))->response()->setStatusCode(200);
    }

    public function destroy(Request $request, int $job): Response
    {
        $job = $this->findJob($request, $job);
        $this->authorize('delete', $job);

        $job->delete();

        return response()->noContent();
    }

    private function findJob(Request $request, int $id): JobPost
    {
        return JobPost::query()
            ->where('company_id', $this->company($request)->id)
            ->findOrFail($id);
    }

    /**
     * Autorizează tranzia spre statusul cerut (regulile din JobPostPolicy) și o aplică.
     */
    private function applyStatus(JobPost $job, JobStatus $status): JobPost
    {
        if ($status === JobStatus::Published) {
            $this->authorize('publish', $job);
        } elseif ($job->status === JobStatus::Rejected) {
            throw new AuthorizationException('Anunțul a fost respins de moderator; doar un moderator îl poate restabili.');
        } else {
            $this->authorize('update', $job);
        }

        return $this->jobs->changeStatus($job, $status);
    }
}
