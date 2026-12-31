<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationTimeline;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\User;
use App\Notifications\JobApplicationReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;

/**
 * Candidatura persoanei la un anunț publicat. Persoana alege unul dintre CV-urile ei; o singură candidatură per anunț.
 * După retragere poate aplica din nou, cât timp anunțul e publicat.
 */
class JobApplicationController extends Controller
{
    public function store(Request $request, int $job, ApplicationTimeline $timeline): RedirectResponse
    {
        $user = $request->user();

        $posting = JobPost::query()->listed()->with('company')->findOrFail($job);

        $validated = $request->validate([
            'resume_id' => ['required', Rule::exists('resumes', 'id')->where('user_id', $user->id)->whereNull('deleted_at')],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = JobApplication::query()->firstOrCreate(
            ['job_post_id' => $posting->id, 'user_id' => $user->id],
            ['resume_id' => $validated['resume_id'], 'message' => $validated['message'] ?? null],
        );

        $sent = $application->wasRecentlyCreated;

        if (! $sent && $application->isWithdrawn()) {
            $timeline->reapplied($application, (int) $validated['resume_id'], $validated['message'] ?? null);
            $sent = true;
        }

        if ($sent) {
            $this->notifyCompany($posting, $application);
        }

        return redirect()
            ->route('jobs.show', ['locale' => App::getLocale(), 'job' => $posting->id])
            ->with('status', $sent ? 'job-applied' : 'job-already-applied');
    }

    /**
     * Emailul „candidatură nouă” merge la proprietarii companiei și la membrul care a creat anunțul.
     */
    private function notifyCompany(JobPost $job, JobApplication $application): void
    {
        $job->company->members()->whereNull('suspended_at')->get()
            ->filter(fn (User $member) => $member->id === $job->created_by || $member->ownsCompany($job->company))
            ->each(fn (User $member) => $member->notify((new JobApplicationReceived($application))->locale($member->preferredLanguage())));
    }
}
