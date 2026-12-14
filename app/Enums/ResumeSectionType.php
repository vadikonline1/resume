<?php

namespace App\Enums;

/**
 * Tipurile de secțiuni ale unui CV (ordinea Europass).
 * Datele personale nu sunt o secțiune: stau în resume_personal și formează antetul CV-ului.
 */
enum ResumeSectionType: string
{
    case Summary = 'summary';
    case Experience = 'experience';
    case Education = 'education';
    case Languages = 'languages';
    case DigitalSkills = 'digital_skills';
    case Skills = 'skills';
    case Certificates = 'certificates';
    case Projects = 'projects';
    case Volunteering = 'volunteering';
    case DrivingLicence = 'driving_licence';
    case Hobbies = 'hobbies';
    case References = 'references';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Summary => __('About me'),
            self::Experience => __('Work experience'),
            self::Education => __('Education and training'),
            self::Languages => __('Language skills'),
            self::DigitalSkills => __('Digital skills'),
            self::Skills => __('Skills'),
            self::Certificates => __('Certificates'),
            self::Projects => __('Projects'),
            self::Volunteering => __('Volunteering'),
            self::DrivingLicence => __('Driving licence'),
            self::Hobbies => __('Hobbies and interests'),
            self::References => __('References'),
            self::Custom => __('Custom section'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Summary => 'user',
            self::Experience => 'briefcase',
            self::Education => 'academic-cap',
            self::Languages => 'language',
            self::DigitalSkills => 'computer-desktop',
            self::Skills => 'sparkles',
            self::Certificates => 'check-badge',
            self::Projects => 'rocket-launch',
            self::Volunteering => 'heart',
            self::DrivingLicence => 'truck',
            self::Hobbies => 'puzzle-piece',
            self::References => 'chat-bubble-left-right',
            self::Custom => 'squares-plus',
        };
    }

    /**
     * Câmpurile formularului unui element din secțiune.
     * Valori posibile: title, subtitle, location, dates, url, level, cefr, categories, description.
     *
     * @return list<string>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Summary => ['description'],
            self::Experience, self::Volunteering => ['title', 'subtitle', 'location', 'dates', 'description'],
            self::Education => ['title', 'subtitle', 'location', 'dates', 'description'],
            self::Languages => ['title', 'cefr'],
            self::DigitalSkills => ['title', 'level'],
            self::Skills => ['title', 'level', 'description'],
            self::Certificates => ['title', 'subtitle', 'dates', 'url', 'description'],
            self::Projects => ['title', 'subtitle', 'dates', 'url', 'description'],
            self::DrivingLicence => ['categories'],
            self::Hobbies => ['title', 'description'],
            self::References => ['title', 'subtitle', 'description'],
            self::Custom => ['title', 'subtitle', 'location', 'dates', 'url', 'description'],
        };
    }

    public function hasField(string $field): bool
    {
        return in_array($field, $this->fields(), true);
    }

    /**
     * Eticheta câmpului „title” sau „subtitle” pentru tipul de secțiune.
     */
    public function fieldLabel(string $field): string
    {
        return match ([$this, $field]) {
            [self::Experience, 'title'], [self::Volunteering, 'title'] => __('Position'),
            [self::Experience, 'subtitle'], [self::Volunteering, 'subtitle'] => __('Employer or organization'),
            [self::Education, 'title'] => __('Qualification'),
            [self::Education, 'subtitle'] => __('Institution'),
            [self::Languages, 'title'] => __('Language'),
            [self::DigitalSkills, 'title'], [self::Skills, 'title'] => __('Skill'),
            [self::Certificates, 'title'] => __('Certificate'),
            [self::Certificates, 'subtitle'] => __('Issued by'),
            [self::Projects, 'title'] => __('Project'),
            [self::Projects, 'subtitle'] => __('Role'),
            [self::DrivingLicence, 'categories'], [self::DrivingLicence, 'title'] => __('Categories'),
            [self::Hobbies, 'title'] => __('Hobby or interest'),
            [self::References, 'title'] => __('Name'),
            [self::References, 'subtitle'] => __('Position and company'),
            [self::Summary, 'description'] => __('Short presentation'),
            [self::References, 'description'] => __('Contact details'),
            default => match ($field) {
                'title' => __('Title'),
                'subtitle' => __('Subtitle'),
                'location' => __('Location'),
                'url' => __('Link'),
                'level' => __('Level'),
                'description' => __('Description'),
                default => $field,
            },
        };
    }

    /**
     * Secțiunile care pot apărea de mai multe ori în același CV.
     */
    public function isRepeatable(): bool
    {
        return $this === self::Custom;
    }

    /**
     * Rezumatul are un singur element (textul de prezentare).
     */
    public function isSingleItem(): bool
    {
        return $this === self::Summary;
    }

    /**
     * Secțiunea se editează printr-un singur formular (textul de prezentare, categoriile permisului).
     */
    public function hasSingleForm(): bool
    {
        return $this->isSingleItem() || $this === self::DrivingLicence;
    }

    /**
     * Elementele consecutive cu același angajator / aceeași instituție se afișează grupate:
     * organizația o singură dată, apoi pozițiile (posturile, studiile) de la ea.
     */
    public function groupsBySubtitle(): bool
    {
        return in_array($this, [self::Experience, self::Education, self::Volunteering], true);
    }

    /**
     * Secțiunile de competențe se pot completa rapid, mai multe deodată (separate prin virgulă).
     */
    public function supportsQuickAdd(): bool
    {
        return in_array($this, [self::Skills, self::DigitalSkills], true);
    }

    /**
     * Secțiunile create automat pentru un CV nou.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::Summary, self::Experience, self::Education, self::Languages, self::DigitalSkills, self::Skills];
    }
}
