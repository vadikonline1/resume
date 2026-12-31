<?php

namespace App\Jobs;

use App\Ai\AiUnavailable;
use App\Ai\CandidateEvaluator;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Evaluează o candidatură în coadă, cu AI-ul celui care a cerut evaluarea. Dacă AI-ul nu mai e disponibil
 * (consimțământ retras, plafon atins, cheie ștearsă), jobul se oprește fără reîncercări.
 */
class EvaluateJobApplication implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public int $jobApplicationId, public int $actorId) {}

    public function handle(CandidateEvaluator $evaluator): void
    {
        $application = JobApplication::query()->active()->whereHas('job')->with('job')->find($this->jobApplicationId);
        $actor = User::query()->find($this->actorId);

        if ($application === null || $actor === null) {
            return;
        }

        try {
            $evaluator->evaluate($application, $actor);
        } catch (AiUnavailable $e) {
            Log::info('AI evaluation skipped', ['application' => $application->id, 'reason' => $e->reason]);
        }
    }
}
