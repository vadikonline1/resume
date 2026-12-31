<?php

namespace App\Gdpr;

use App\Models\ApplicationEvent;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\ResumeViewDaily;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Datele personale ale utilizatorului, ca structură (docs/PLAN.md §12, dreptul de acces și portabilitate).
 *
 * Conține: contul, apartenența la companii, tokenurile API (fără valorile lor), fiecare CV cu toate
 * secțiunile și traducerile, statisticile zilnice agregate, trimiterile de CV pe email, candidaturile (cu
 * cronologia și evaluarea AI) și conversațiile cu companiile. Nu conține
 * adresele de IP, vizitatorii individuali sau jurnalul tehnic: acestea nu sunt păstrate pe numele utilizatorului.
 */
class PersonalDataExport
{
    /**
     * @return array<string, mixed>
     */
    public function data(User $user): array
    {
        $user->load('companies');

        return [
            'format' => 'resume-personal-data',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'locale' => $user->locale,
                'created_at' => $user->created_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            ],
            'companies' => $user->companies->map(fn ($company) => [
                'name' => $company->name,
                'role' => $company->getRelationValue('pivot')->getAttribute('role'),
                'joined_at' => $company->getRelationValue('pivot')->getAttribute('created_at'),
            ])->values()->all(),
            'api_tokens' => $user->tokens()->get()->map(fn ($token) => [
                'name' => $token->name,
                'abilities' => $token->abilities,
                'created_at' => $token->created_at?->toIso8601String(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
            ])->values()->all(),
            'resumes' => $this->resumes($user),
            'job_applications' => $this->applications($user),
            'conversations' => $this->conversations($user),
            'emails_sent' => ResumeSend::query()
                ->where('user_id', $user->id)
                ->with(['resume:id,slug', 'events'])
                ->orderBy('id')
                ->get()
                ->map(fn (ResumeSend $send) => [
                    'resume_slug' => $send->resume?->slug,
                    'recipient_email' => $send->recipient_email,
                    'subject' => $send->subject,
                    'locale' => $send->locale,
                    'status' => $send->status,
                    'sent_at' => $send->sent_at?->toIso8601String(),
                    'response' => $send->response?->value,
                    'timeline' => $this->timeline($send->events),
                ])->values()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function applications(User $user): array
    {
        return JobApplication::query()
            ->where('user_id', $user->id)
            ->with(['job' => fn ($query) => $query->withTrashed()->with('company'), 'resume:id,slug', 'events', 'evaluation'])
            ->orderBy('id')
            ->get()
            ->map(fn (JobApplication $application) => [
                'job' => $application->job->getTranslations('title'),
                'company' => $application->job->company->name,
                'resume_slug' => $application->resume?->slug,
                'message' => $application->message,
                'status' => $application->status->value,
                'applied_at' => $application->created_at->toIso8601String(),
                'ai_evaluation' => $application->evaluation ? [
                    'verdict' => $application->evaluation->verdict->value,
                    'score' => $application->evaluation->score,
                    'reason' => $application->evaluation->reason,
                    'checks' => $application->evaluation->checks,
                    'evaluated_at' => $application->evaluation->evaluated_at->toIso8601String(),
                ] : null,
                'timeline' => $this->timeline($application->events),
            ])->values()->all();
    }

    /**
     * Conversațiile ca persoană; ale companiei aparțin companiei, nu contului.
     *
     * @return array<int, array<string, mixed>>
     */
    private function conversations(User $user): array
    {
        return Conversation::query()
            ->where('user_id', $user->id)
            ->with(['company', 'messages'])
            ->orderBy('id')
            ->get()
            ->map(fn (Conversation $conversation) => [
                'company' => $conversation->company->name,
                'blocked_at' => $conversation->blocked_at?->toIso8601String(),
                'messages' => $conversation->messages->map(fn (ConversationMessage $message) => [
                    'from' => $message->from_company ? 'company' : 'me',
                    'body' => $message->body,
                    'sent_at' => $message->created_at->toIso8601String(),
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * @param  Collection<int, ApplicationEvent>  $events
     * @return array<int, array<string, mixed>>
     */
    private function timeline(Collection $events): array
    {
        return $events->map(fn (ApplicationEvent $event) => [
            'type' => $event->type,
            'status' => $event->status?->value,
            'actor' => $event->actor,
            'at' => $event->occurred_at->toIso8601String(),
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function resumes(User $user): array
    {
        return Resume::query()
            ->where('user_id', $user->id)
            ->with(['personal', 'sections.items'])
            ->orderBy('id')
            ->get()
            ->map(fn (Resume $resume) => [
                ...$this->without($this->withTranslations($resume), ['id', 'user_id', 'photo_path']),
                'has_photo' => filled($resume->photo_path),
                'personal' => $resume->personal
                    ? $this->without($this->withTranslations($resume->personal), ['id', 'resume_id'])
                    : null,
                'sections' => $resume->sections->map(fn ($section) => [
                    ...$this->without($this->withTranslations($section), ['id', 'resume_id']),
                    'items' => $section->items->map(fn ($item) => $this->without($this->withTranslations($item), ['id', 'resume_section_id', 'resume_id']))->values()->all(),
                ])->values()->all(),
                'daily_stats' => ResumeViewDaily::query()
                    ->where('resume_id', $resume->id)
                    ->orderBy('day')
                    ->get(['day', 'locale', 'views', 'pdf_views', 'visitors'])
                    ->map(fn ($row) => [
                        'day' => (string) $row->day,
                        'locale' => $row->locale,
                        'views' => $row->views,
                        'pdf_views' => $row->pdf_views,
                        'visitors' => $row->visitors,
                    ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Atributele modelului cu toate traducerile (nu doar limba curentă) și cu câmpurile criptate decriptate.
     *
     * @return array<string, mixed>
     */
    private function withTranslations(Model $model): array
    {
        $data = $model->toArray();

        if (! method_exists($model, 'getTranslatableAttributes') || ! method_exists($model, 'getTranslations')) {
            return $data;
        }

        foreach ($model->getTranslatableAttributes() as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $data[$attribute] = $model->getTranslations($attribute);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function without(array $data, array $keys): array
    {
        return array_diff_key($data, array_flip($keys));
    }
}
