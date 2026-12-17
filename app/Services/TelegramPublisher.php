<?php

namespace App\Services;

use App\Enums\JobRemote;
use App\Enums\TelegramPostStatus;
use App\Jobs\PublishToTelegram;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\TelegramPost;
use App\Models\TelegramTopic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Publicarea anunțurilor și a CV-urilor publice în grupul Telegram, în topicul categoriei.
 *
 * Fiecare anunț sau CV se publică cel mult o dată: cât timp există un mesaj „sent” în telegram_posts,
 * nu se mai trimite nimic. CV-urile care nu sunt publice (privat, doar prin link) nu pleacă niciodată.
 */
class TelegramPublisher
{
    public function __construct(private TelegramBot $bot) {}

    /**
     * Pune publicarea în coadă, dacă Telegram e configurat, obiectul e eligibil și nu a fost trimis deja.
     */
    public function schedule(Model $subject): void
    {
        if (! $this->bot->canPublish() || ! $this->isEligible($subject)) {
            return;
        }

        $sent = TelegramPost::query()
            ->where('postable_type', $subject::class)
            ->where('postable_id', $subject->getKey())
            ->where('status', TelegramPostStatus::Sent->value)
            ->exists();

        if (! $sent) {
            PublishToTelegram::dispatch($subject::class, (int) $subject->getKey());
        }
    }

    /**
     * Trimite mesajul despre obiect (apelat din job, pe ID, ca să nu se folosească o copie veche).
     */
    public function publish(string $type, int $id): void
    {
        if (! $this->bot->canPublish()) {
            return;
        }

        $subject = match ($type) {
            JobPost::class => JobPost::query()->find($id),
            Resume::class => Resume::query()->find($id),
            default => null,
        };

        if ($subject === null) {
            return;
        }

        $post = TelegramPost::query()->firstOrNew(['postable_type' => $type, 'postable_id' => $id]);

        if ($post->status === TelegramPostStatus::Sent) {
            return;
        }

        if (! $this->isEligible($subject)) {
            $this->store($post, ['status' => TelegramPostStatus::Skipped, 'last_error' => null]);

            return;
        }

        $chatId = (string) $this->bot->chatId();
        $threadId = TelegramTopic::threadFor($subject->category);

        $this->store($post, [
            'status' => TelegramPostStatus::Pending,
            'chat_id' => $chatId,
            'thread_id' => $threadId,
        ]);

        $response = $this->bot->sendToChat($chatId, $this->message($subject), $threadId);

        if ($response['ok']) {
            $this->store($post, [
                'status' => TelegramPostStatus::Sent,
                'message_id' => $response['message_id'],
                'sent_at' => now(),
                'last_error' => null,
                'attempts' => (int) $post->attempts + 1,
            ]);

            return;
        }

        $this->store($post, [
            'attempts' => (int) $post->attempts + 1,
            'last_error' => Str::limit($response['description'], 500),
            'status' => $response['retryable'] ? TelegramPostStatus::Pending : TelegramPostStatus::Failed,
        ]);

        if ($response['retryable']) {
            // Excepția îl pune în coadă din nou, cu pauza din PublishToTelegram::$backoff.
            throw new RuntimeException('Telegram a răspuns cu eroare: '.$response['description']);
        }
    }

    /**
     * Marchează publicarea ca eșuată după ce s-au epuizat reîncercările.
     */
    public function markFailed(string $type, int $id, string $reason): void
    {
        TelegramPost::query()
            ->where('postable_type', $type)
            ->where('postable_id', $id)
            ->where('status', TelegramPostStatus::Pending->value)
            ->update(['status' => TelegramPostStatus::Failed->value, 'last_error' => Str::limit($reason, 500)]);
    }

    /**
     * Textul mesajului (HTML pentru Telegram). Nu conține e-mail, telefon sau adresa completă.
     */
    public function message(JobPost|Resume $subject): string
    {
        return $subject instanceof JobPost ? $this->jobMessage($subject) : $this->resumeMessage($subject);
    }

    public function isEligible(Model $subject): bool
    {
        return match (true) {
            $subject instanceof JobPost => $subject->isListed(),
            $subject instanceof Resume => $subject->mode() === 'public' && ! $subject->loadMissing('user')->user->isSuspended(),
            default => false,
        };
    }

    private function jobMessage(JobPost $job): string
    {
        $locale = (string) config('app.default_locale');
        $url = route('jobs.show', ['locale' => $locale, 'job' => $job->id]);

        return implode("\n", array_filter([
            '💼 '.__('New job').': <b>'.e($job->text('title', $locale)).'</b>',
            e($job->company->name),
            $job->location ? '📍 '.e($job->location) : null,
            $job->employment_type ? '🕒 '.e($job->employment_type->label()) : null,
            $job->remote !== JobRemote::Onsite ? '🏠 '.e($job->remote->label()) : null,
            ($salary = $job->salaryLabel()) ? '💰 '.e($salary) : null,
            '🔗 '.__('Details').': '.e($url),
        ]));
    }

    private function resumeMessage(Resume $resume): string
    {
        $personal = $resume->personal;
        $locale = $resume->default_locale;
        $url = route('resumes.public', ['locale' => $locale, 'slug' => $resume->slug]);

        $lastName = (string) $personal?->last_name;
        if (! $resume->shows('show_last_name') && $lastName !== '') {
            $lastName = mb_substr($lastName, 0, 1).'.';
        }

        $name = trim(((string) $personal?->first_name).' '.$lastName) ?: $resume->title;
        $headline = (string) $personal?->getTranslation('headline', $locale);
        $place = implode(', ', array_filter([$personal?->city, $personal?->country]));

        return implode("\n", array_filter([
            '👤 '.__('New CV').': <b>'.e($name).'</b>',
            $headline !== '' ? '🎯 '.e($headline) : null,
            $place !== '' ? '📍 '.e($place) : null,
            '🔗 '.__('Details').': '.e($url),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(TelegramPost $post, array $attributes): void
    {
        $post->forceFill($attributes)->save();
    }
}
