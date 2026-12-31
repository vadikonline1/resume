<?php

namespace Database\Seeders;

use App\Models\ApplicationEvent;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Candidatura contului demo la primul anunț al companiei demo, cu un mesaj de la companie (docs/PLAN.md §14A).
 */
class DemoApplicationSeeder extends Seeder
{
    public function run(User $candidate, Company $company): void
    {
        $application = JobApplication::query()->create([
            'job_post_id' => $company->jobPosts()->listed()->orderBy('id')->firstOrFail()->id,
            'user_id' => $candidate->id,
            'resume_id' => $candidate->resumes()->firstOrFail()->id,
            'message' => 'Bună ziua! Mă interesează postul și pot începe luna viitoare.',
            'tracking_token' => JobApplication::newToken(),
        ]);

        // Seederul rulează fără evenimente de model, deci primul pas din cronologie se scrie aici.
        ApplicationEvent::query()->firstOrCreate(
            ['job_application_id' => $application->id, 'type' => ApplicationEvent::TYPE_APPLIED],
            ['user_id' => $candidate->id, 'occurred_at' => now()],
        );

        $conversation = Conversation::query()->create([
            'company_id' => $company->id,
            'user_id' => $candidate->id,
            'last_message_at' => now(),
        ]);

        $conversation->messages()->create([
            'sender_id' => $company->owners()->first()?->id,
            'job_application_id' => $application->id,
            'from_company' => true,
            'body' => 'Bună! Am primit CV-ul tău. Putem vorbi joi, la ora 11?',
        ]);
    }
}
