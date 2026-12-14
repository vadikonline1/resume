<?php

namespace App\Sending;

use App\Jobs\SendResumeEmail;
use App\Models\EmailSuppression;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pregătește trimiterea CV-ului pe email (docs/PLAN.md §8): validarea adreselor, limitele și crearea câte
 * unui rând `resume_sends` per destinatar, urmate de câte un job în coadă.
 */
class ResumeEmailSender
{
    public const REASON_UNSUBSCRIBED = 'unsubscribed';

    public const REASON_DUPLICATE = 'duplicate';

    /**
     * Adresele din câmpul liber (separate prin virgulă, punct și virgulă, spațiu sau rând nou).
     *
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public function parseRecipients(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $valid = [];
        $invalid = [];
        foreach ($parts as $part) {
            $email = Str::lower(trim($part));

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $invalid[] = $part;

                continue;
            }

            $valid[$email] = $email;
        }

        return ['valid' => array_values($valid), 'invalid' => $invalid];
    }

    /**
     * Câte adrese mai poate contacta persoana în ultimele 24 de ore.
     */
    public function remainingToday(User $user): int
    {
        $used = ResumeSend::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        return max(0, (int) config('resumes.send.daily_limit') - $used);
    }

    /**
     * Adresele care nu pot primi CV-ul acum, cu motivul: dezabonate sau deja contactate în ultimele ore.
     *
     * @param  list<string>  $emails
     * @return array<string, string> adresă => motiv (REASON_*)
     */
    public function blocked(User $user, array $emails): array
    {
        $suppressed = EmailSuppression::query()->whereIn('email', $emails)->pluck('email')->all();

        $recent = ResumeSend::query()
            ->where('user_id', $user->id)
            ->whereIn('recipient_email', $emails)
            ->whereIn('status', [ResumeSend::STATUS_QUEUED, ResumeSend::STATUS_SENT])
            ->where('created_at', '>=', now()->subHours((int) config('resumes.send.duplicate_hours')))
            ->pluck('recipient_email')
            ->all();

        $blocked = [];
        foreach ($emails as $email) {
            if (in_array($email, $suppressed, true)) {
                $blocked[$email] = self::REASON_UNSUBSCRIBED;
            } elseif (in_array($email, $recent, true)) {
                $blocked[$email] = self::REASON_DUPLICATE;
            }
        }

        return $blocked;
    }

    /**
     * Creează câte un rând per adresă și pune fiecare trimitere în coadă.
     *
     * @param  list<string>  $emails  adrese deja validate și verificate cu blocked()
     * @return Collection<int, ResumeSend>
     */
    public function queue(User $user, Resume $resume, array $emails, string $subject, ?string $message, string $locale, bool $attachPdf): Collection
    {
        return collect($emails)->map(function (string $email) use ($user, $resume, $subject, $message, $locale, $attachPdf): ResumeSend {
            $send = ResumeSend::query()->create([
                'user_id' => $user->id,
                'resume_id' => $resume->id,
                'recipient_email' => $email,
                'recipient_domain' => Str::after($email, '@'),
                'subject' => $subject,
                'message' => $message,
                'locale' => $locale,
                'attach_pdf' => $attachPdf,
                'tracking_token' => ResumeSend::newToken(),
                'status' => ResumeSend::STATUS_QUEUED,
            ]);

            SendResumeEmail::dispatch($send->id);

            return $send;
        });
    }
}
