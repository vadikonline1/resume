<?php

namespace App\Enums;

/**
 * Statusul unei candidaturi din perspectiva companiei: pe platformă (job_applications.status) sau la un CV trimis
 * pe email (resume_sends.response). „Fără răspuns” apare doar la email, automat, după trei luni (docs/PLAN.md §8).
 */
enum ApplicationStatus: string
{
    case Pending = 'pending';

    case Accepted = 'accepted';

    case Rejected = 'rejected';

    case NoResponse = 'no_response';

    /**
     * Statusurile pe care le poate alege compania (fără „fără răspuns”, care e automat).
     *
     * @return list<self>
     */
    public static function chosenByCompany(): array
    {
        return [self::Pending, self::Accepted, self::Rejected];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Accepted => __('Accepted'),
            self::Rejected => __('Rejected'),
            self::NoResponse => __('No reply'),
        };
    }

    /** Textul butonului din emailul companiei. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Pending => __('Keep pending'),
            self::Accepted => __('Accept'),
            self::Rejected => __('Reject'),
            self::NoResponse => $this->label(),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Accepted => 'green',
            self::Rejected => 'red',
            self::NoResponse => 'zinc',
        };
    }
}
