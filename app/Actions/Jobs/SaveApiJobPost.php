<?php

namespace App\Actions\Jobs;

use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

/**
 * Scrierea anunțurilor prin API (docs/PLAN.md §4, Faza 10). Regulile de autorizare sunt în controller;
 * aici doar se aplică datele validate și tranzițiile de status.
 */
class SaveApiJobPost
{
    /** Câmpurile scalare care se pot trimite prin API. */
    private const ATTRIBUTES = ['location', 'remote', 'employment_type', 'salary_min', 'salary_max', 'currency', 'apply_url', 'apply_email'];

    /** Limbile acceptate pentru titlu și descriere. */
    private const LOCALES = ['ro', 'ru', 'en'];

    /**
     * Anunț nou, întotdeauna ciornă; statusul cerut se aplică după salvare (cu autorizare separată).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $user, array $data, ?string $externalId = null): JobPost
    {
        $job = new JobPost([
            'company_id' => $company->id,
            'created_by' => $user->id,
            'source' => 'api',
            'external_id' => $externalId,
            'status' => JobStatus::Draft,
            'remote' => JobRemote::Onsite,
        ]);

        $this->apply($job, $data, replace: true);
        $job->save();

        return $job;
    }

    /**
     * Actualizare parțială (PATCH-like): câmpurile absente rămân neschimbate.
     * Titlul și descrierea trimise înlocuiesc toate traducerile.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(JobPost $job, array $data): JobPost
    {
        $this->apply($job, $data, replace: false);
        $job->save();

        return $job;
    }

    /**
     * Înlocuire completă (PUT pe ID-ul extern): câmpurile absente devin goale.
     *
     * @param  array<string, mixed>  $data
     */
    public function replace(JobPost $job, array $data): JobPost
    {
        $this->apply($job, $data, replace: true);
        $job->save();

        return $job;
    }

    /**
     * Aplică tranzițiile de status. Republicarea unui anunț încă activ nu schimbă termenul.
     */
    public function changeStatus(JobPost $job, JobStatus $target): JobPost
    {
        match ($target) {
            JobStatus::Published => $job->isListed() ? null : $job->publish(),
            JobStatus::Closed => $job->status === JobStatus::Closed ? null : $job->close(),
            JobStatus::Draft => $job->status === JobStatus::Draft ? null : $job->update(['status' => JobStatus::Draft]),
            JobStatus::Rejected => null,
        };

        return $job->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(JobPost $job, array $data, bool $replace): void
    {
        foreach (self::ATTRIBUTES as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $job->{$attribute} = $data[$attribute];
            } elseif ($replace) {
                $job->{$attribute} = $attribute === 'remote' ? JobRemote::Onsite : null;
            }
        }

        foreach (['title', 'description'] as $field) {
            $given = $data[$field] ?? null;

            if (! is_array($given)) {
                continue;
            }

            foreach (self::LOCALES as $locale) {
                $job->setTranslation($field, $locale, (string) ($given[$locale] ?? ''));
            }
        }
    }
}
