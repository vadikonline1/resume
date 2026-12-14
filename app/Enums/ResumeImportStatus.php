<?php

namespace App\Enums;

enum ResumeImportStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Review = 'review';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded, self::Processing => __('Processing'),
            self::Review => __('Ready for review'),
            self::Done => __('Imported'),
            self::Failed => __('Failed'),
        };
    }

    public function isPending(): bool
    {
        return $this === self::Uploaded || $this === self::Processing;
    }
}
