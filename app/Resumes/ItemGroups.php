<?php

namespace App\Resumes;

use App\Models\ResumeItem;
use App\Models\ResumeSection;
use Illuminate\Support\Collection;

/**
 * Grupează elementele consecutive cu aceeași organizație (angajator, instituție), după textul
 * din limba principală. Folosit de editor pentru „mai multe poziții la aceeași companie”.
 */
final class ItemGroups
{
    /**
     * @return Collection<int, Collection<int, ResumeItem>>
     */
    public static function for(ResumeSection $section, string $defaultLocale): Collection
    {
        /** @var Collection<int, Collection<int, ResumeItem>> $groups */
        $groups = collect();
        $key = null;

        foreach ($section->items as $entry) {
            $entryKey = $section->type->groupsBySubtitle()
                ? mb_strtolower(trim((string) $entry->getTranslation('subtitle', $defaultLocale, false)))
                : '';

            $last = $groups->last();

            if ($entryKey !== '' && $entryKey === $key && $last !== null) {
                $last->push($entry);
            } else {
                $groups->push(collect([$entry]));
            }

            $key = $entryKey;
        }

        return $groups;
    }

    /**
     * @return Collection<int, ResumeItem>
     */
    public static function of(ResumeItem $item, string $defaultLocale): Collection
    {
        return self::for($item->section, $defaultLocale)->first(fn (Collection $group) => $group->contains('id', $item->id)) ?? collect([$item]);
    }
}
