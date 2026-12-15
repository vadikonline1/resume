<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;

/**
 * Candidatura persoanei la un anunț publicat. Persoana alege unul dintre CV-urile ei; o singură candidatură per anunț.
 */
class JobApplicationController extends Controller
{
    public function store(Request $request, int $job): RedirectResponse
    {
        $user = $request->user();

        $posting = JobPost::query()->listed()->findOrFail($job);

        $validated = $request->validate([
            'resume_id' => ['required', Rule::exists('resumes', 'id')->where('user_id', $user->id)->whereNull('deleted_at')],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = JobApplication::query()->firstOrCreate(
            ['job_post_id' => $posting->id, 'user_id' => $user->id],
            ['resume_id' => $validated['resume_id'], 'message' => $validated['message'] ?? null],
        );

        $status = $application->wasRecentlyCreated ? 'job-applied' : 'job-already-applied';

        return redirect()
            ->route('jobs.show', ['locale' => App::getLocale(), 'job' => $posting->id])
            ->with('status', $status);
    }
}
