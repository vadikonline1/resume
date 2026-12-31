<?php

namespace App\Http\Controllers;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\PostCategory;
use App\Models\JobApplication;
use App\Models\JobPost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Anunțurile publice (docs/PLAN.md §4, §10): /{locale}/jobs și /{locale}/jobs/{id}.
 */
class PublicJobController extends Controller
{
    public function redirect(): RedirectResponse
    {
        return redirect()->route('jobs.index', ['locale' => App::getLocale()]);
    }

    public function redirectShow(int $job): RedirectResponse
    {
        return redirect()->route('jobs.show', ['locale' => App::getLocale(), 'job' => $job]);
    }

    public function index(Request $request): View
    {
        $validated = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(PostCategory::class)],
            'location' => ['nullable', 'string', 'max:150'],
            'remote' => ['nullable', 'in:'.implode(',', array_column(JobRemote::cases(), 'value'))],
            'employment_type' => ['nullable', 'in:'.implode(',', array_column(EmploymentType::cases(), 'value'))],
        ])->validate();

        $jobs = JobPost::query()
            ->listed()
            ->with('company')
            ->filter($validated)
            ->latest('published_at')
            ->paginate((int) config('jobs.per_page'))
            ->withQueryString();

        return view('jobs.index', [
            'jobs' => $jobs,
            'filters' => $validated,
        ]);
    }

    public function show(Request $request, int $job): View
    {
        $posting = JobPost::query()->listed()->with('company')->findOrFail($job);
        $user = $request->user();
        $isCandidate = $user?->isPerson() ?? false;

        // După autentificare, candidatul revine la anunțul la care voia să aplice.
        if ($user === null) {
            redirect()->setIntendedUrl($request->url());
        }

        return view('jobs.show', [
            'job' => $posting,
            'resumes' => $isCandidate ? $user->resumes()->orderBy('title')->get(['id', 'title']) : collect(),
            'application' => $isCandidate
                ? JobApplication::query()->where('job_post_id', $posting->id)->where('user_id', $user->id)->with('resume:id,title')->first()
                : null,
        ]);
    }
}
