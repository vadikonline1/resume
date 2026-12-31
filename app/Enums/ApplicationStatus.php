<?php

namespace App\Enums;

/**
 * Statusul unei candidaturi din perspectiva companiei: pe platformă (job_applications.status) sau la un CV trimis
 * pe email (resume_sends.response). „Fără răspuns” apare doar la email, automat, după trei luni (docs/PLAN.md §8).
 */
enum ApplicationStatus: string
{
    case Pending = 'pending';

    case Interview = 'interview';

    case Accepted = 'accepted';

    case Rejected = 'rejected';

    case NoResponse = 'no_response';

    /** Retrasă de candidat (doar pe platformă). */
    case Withdrawn = 'withdrawn';

    /**
     * Răspunsurile din emailul companiei (fără „fără răspuns”, care e automat).
     *
     * @return list<self>
     */
    public static function chosenByCompany(): array
    {
        return [self::Pending, self::Accepted, self::Rejected];
    }

    /**
     * Etapele unei candidaturi pe platformă, alese de companie.
     *
     * @return list<self>
     */
    public static function platformStages(): array
    {
        return [self::Pending, self::Interview, self::Accepted, self::Rejected];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Interview => __('Interview'),
            self::Accepted => __('Accepted'),
            self::Rejected => __('Rejected'),
            self::NoResponse => __('No reply'),
            self::Withdrawn => __('Withdrawn'),
        };
    }

    /** Textul butonului din emailul companiei. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Pending => __('Keep pending'),
            self::Accepted => __('Accept'),
            self::Rejected => __('Reject'),
            self::Interview, self::NoResponse, self::Withdrawn => $this->label(),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Interview => 'blue',
            self::Accepted => 'green',
            self::Rejected => 'red',
            self::NoResponse, self::Withdrawn => 'zinc',
        };
    }
}
