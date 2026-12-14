<?php

namespace App\Gdpr;

use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\ResumeViewDaily;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * Datele personale ale utilizatorului, ca structură (docs/PLAN.md §12, dreptul de acces și portabilitate).
 *
 * Conține: contul, apartenența la companii, tokenurile API (fără valorile lor), fiecare CV cu toate
 * secțiunile și traducerile, statisticile zilnice agregate și trimiterile de CV pe email. Nu conține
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
            'emails_sent' => ResumeSend::query()
                ->where('user_id', $user->id)
                ->with('resume:id,slug')
                ->orderBy('id')
                ->get()
                ->map(fn (ResumeSend $send) => [
                    'resume_slug' => $send->resume?->slug,
                    'recipient_email' => $send->recipient_email,
                    'subject' => $send->subject,
                    'locale' => $send->locale,
                    'status' => $send->status,
                    'sent_at' => $send->sent_at?->toIso8601String(),
                ])->values()->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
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

        if (! in_array(HasTranslations::class, class_uses_recursive($model), true)) {
            return $data;
        }

        /** @var Model&HasTranslations $model */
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
