<?php

namespace App\Imports\Parsers;

/**
 * Titlurile de secțiuni din CV-uri în română, rusă și engleză (inclusiv cele din PDF-ul LinkedIn și Europass).
 * Cheile speciale: „personal” (date de contact) și „custom” (secțiune personalizată cu titlul original).
 */
class SectionHeadings
{
    /** @var array<string, list<string>> */
    private const HEADINGS = [
        'personal' => [
            'contact', 'contacts', 'contact information', 'contact details', 'personal information', 'personal details', 'personal data',
            'date de contact', 'contacte', 'informații personale', 'date personale', 'informatii personale',
            'контакты', 'контактная информация', 'контактные данные', 'личная информация', 'личные данные', 'персональные данные',
        ],
        'summary' => [
            'summary', 'about', 'about me', 'profile', 'professional summary', 'career objective', 'objective', 'personal statement', 'professional profile',
            'despre mine', 'profil', 'profil profesional', 'rezumat', 'rezumat profesional', 'obiectiv', 'prezentare',
            'обо мне', 'о себе', 'профиль', 'краткая информация', 'общая информация', 'цель', 'профессиональный профиль', 'сводка',
        ],
        'experience' => [
            'experience', 'work experience', 'professional experience', 'employment history', 'employment', 'work history', 'career history',
            'experiență', 'experiență profesională', 'experiența profesională', 'experiență de muncă', 'experienta profesionala', 'experienta', 'istoric profesional', 'activitate profesională',
            'опыт', 'опыт работы', 'профессиональный опыт', 'трудовая деятельность', 'места работы', 'трудовой опыт',
        ],
        'education' => [
            'education', 'education and training', 'education & training', 'studies', 'academic background', 'qualifications',
            'educație', 'educatie', 'educație și formare', 'educație și formare profesională', 'studii', 'formare', 'pregătire profesională',
            'образование', 'образование и обучение', 'обучение', 'учеба',
        ],
        'languages' => [
            'languages', 'language skills', 'language', 'foreign languages',
            'limbi', 'limbi străine', 'limbi straine', 'competențe lingvistice', 'cunoașterea limbilor', 'limbi cunoscute',
            'языки', 'знание языков', 'владение языками', 'иностранные языки', 'языковые навыки',
        ],
        'digital_skills' => [
            'digital skills', 'computer skills', 'technical skills', 'it skills', 'technologies', 'tech stack', 'software',
            'competențe digitale', 'abilități digitale', 'competențe tehnice', 'cunoștințe pc', 'competente digitale', 'tehnologii', 'abilități tehnice',
            'цифровые навыки', 'компьютерные навыки', 'технические навыки', 'технологии', 'знание пк', 'it навыки',
        ],
        'skills' => [
            'skills', 'top skills', 'key skills', 'core skills', 'competences', 'competencies', 'soft skills', 'abilities',
            'competențe', 'competente', 'abilități', 'aptitudini', 'competențe principale', 'competențe personale', 'calități',
            'навыки', 'ключевые навыки', 'основные навыки', 'умения', 'профессиональные навыки', 'компетенции', 'личные качества',
        ],
        'certificates' => [
            'certifications', 'certificates', 'licenses & certifications', 'licenses and certifications', 'certification',
            'certificări', 'certificate', 'certificari', 'licențe și certificări',
            'сертификаты', 'сертификация', 'лицензии и сертификаты',
        ],
        'projects' => ['projects', 'personal projects', 'proiecte', 'проекты'],
        'volunteering' => [
            'volunteering', 'volunteer experience', 'volunteer work',
            'voluntariat', 'experiență de voluntariat', 'activitate de voluntariat',
            'волонтерство', 'волонтёрство', 'волонтерский опыт',
        ],
        'driving_licence' => [
            'driving licence', 'driving license', "driver's license", 'permis de conducere', 'permis auto',
            'водительское удостоверение', 'водительские права', 'права',
        ],
        'hobbies' => ['hobbies', 'interests', 'hobbies and interests', 'hobby-uri', 'hobby', 'interese', 'pasiuni', 'хобби', 'интересы', 'увлечения'],
        'references' => ['references', 'referințe', 'referinte', 'recomandări', 'рекомендации', 'рекомендатели'],
        'custom' => [
            'honors-awards', 'honors & awards', 'honors and awards', 'awards', 'achievements', 'publications', 'courses', 'patents', 'conferences', 'trainings',
            'premii', 'distincții', 'realizări', 'publicații', 'cursuri', 'traininguri', 'conferințe',
            'награды', 'достижения', 'публикации', 'курсы', 'тренинги', 'конференции', 'патенты',
        ],
    ];

    /** @var array<string, string>|null */
    private static ?array $lookup = null;

    /**
     * Tipul secțiunii pentru un rând care arată ca un titlu, sau null.
     */
    public static function match(string $line): ?string
    {
        $line = trim($line);
        if ($line === '' || mb_strlen($line) > 45 || preg_match('/[@\d]|https?:/u', $line)) {
            return null;
        }

        $key = self::key($line);

        return self::lookup()[$key] ?? null;
    }

    private static function key(string $line): string
    {
        $key = mb_strtolower($line);
        $key = str_replace(['ş', 'ţ'], ['ș', 'ț'], $key);
        $key = preg_replace('/[\s:.\-–—•]+$/u', '', $key) ?? $key;
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;

        return trim($key);
    }

    /**
     * @return array<string, string>
     */
    private static function lookup(): array
    {
        if (self::$lookup === null) {
            self::$lookup = [];
            foreach (self::HEADINGS as $type => $names) {
                foreach ($names as $name) {
                    self::$lookup[self::key($name)] = $type;
                }
            }
        }

        return self::$lookup;
    }
}
