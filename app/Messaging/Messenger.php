<?php

namespace App\Messaging;

use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\NewConversationMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Mesajele directe dintre companii și candidați (docs/PLAN.md §14A). Adresele de email nu se arată niciunei părți.
 *
 * O companie poate începe o conversație doar cu cine a candidat la un anunț al ei sau, dacă e verificată,
 * cu cine a acceptat ca firmele să-i găsească CV-ul. Candidatul poate doar să răspundă și poate bloca firma.
 */
class Messenger
{
    /**
     * @throws MessageRefused
     */
    public function toCandidate(User $sender, Company $company, User $candidate, string $body, ?JobApplication $application = null): ConversationMessage
    {
        $conversation = Conversation::query()->where('company_id', $company->id)->where('user_id', $candidate->id)->first();

        if ($candidate->isSuspended() || $conversation?->isBlocked()) {
            throw new MessageRefused(__('This candidate does not accept messages from your company.'));
        }

        if ($conversation === null) {
            if (! $this->mayStart($company, $candidate)) {
                throw new MessageRefused(__('You can write only to candidates who applied to your postings or who agreed to be found by companies.'));
            }

            if (Conversation::query()->where('company_id', $company->id)->where('created_at', '>=', now()->subDay())->count() >= (int) config('messaging.new_conversations_per_day')) {
                throw new MessageRefused(__('Your company reached the daily limit of new conversations. Try again tomorrow.'));
            }
        }

        $this->throttle($sender);

        $conversation ??= Conversation::query()->createOrFirst(['company_id' => $company->id, 'user_id' => $candidate->id]);
        $message = $this->store($conversation, $sender, true, $body, $application);

        $candidate->notify((new NewConversationMessage($message))->locale($candidate->preferredLanguage()));

        return $message;
    }

    /**
     * Răspunsul într-o conversație existentă, de oricare parte.
     *
     * @throws MessageRefused
     */
    public function reply(User $sender, Conversation $conversation, string $body): ConversationMessage
    {
        if ($sender->isCompany()) {
            if ($conversation->candidate === null) {
                throw new MessageRefused(__('This candidate does not accept messages from your company.'));
            }

            return $this->toCandidate($sender, $conversation->company, $conversation->candidate, $body);
        }

        if ($conversation->isBlocked()) {
            throw new MessageRefused(__('You blocked this company. Unblock it to write again.'));
        }

        $this->throttle($sender);

        $message = $this->store($conversation, $sender, false, $body);

        // Anunțăm membrii care au scris în conversație; dacă nu mai sunt în companie, proprietarii ei.
        $writers = $conversation->messages()->where('from_company', true)->pluck('sender_id')->filter()->unique();
        $members = $conversation->company->members()->whereNull('suspended_at')->get();
        $recipients = $members->whereIn('id', $writers);

        if ($recipients->isEmpty()) {
            $recipients = $conversation->company->owners()->whereNull('suspended_at')->get();
        }

        foreach ($recipients as $member) {
            Notification::send($member, (new NewConversationMessage($message))->locale($member->preferredLanguage()));
        }

        return $message;
    }

    /**
     * Compania are un temei să-i scrie prima candidatului.
     */
    public function mayStart(Company $company, User $candidate): bool
    {
        $applied = JobApplication::query()
            ->active()
            ->where('user_id', $candidate->id)
            ->whereHas('job', fn ($query) => $query->where('company_id', $company->id))
            ->exists();

        return $applied || ($company->isVerified() && Resume::query()->findableByCompanies()->where('user_id', $candidate->id)->exists());
    }

    private function store(Conversation $conversation, User $sender, bool $fromCompany, string $body, ?JobApplication $application = null): ConversationMessage
    {
        return DB::transaction(function () use ($conversation, $sender, $fromCompany, $body, $application): ConversationMessage {
            $message = $conversation->messages()->create([
                'sender_id' => $sender->id,
                'job_application_id' => $application?->id,
                'from_company' => $fromCompany,
                'body' => trim($body),
            ]);

            $conversation->update(['last_message_at' => now()]);

            return $message;
        });
    }

    /**
     * @throws MessageRefused
     */
    private function throttle(User $sender): void
    {
        if (! RateLimiter::attempt('messages:'.$sender->id, (int) config('messaging.messages_per_hour'), fn () => true, 3600)) {
            throw new MessageRefused(__('Too many messages in a short time. Try again later.'));
        }
    }
}
