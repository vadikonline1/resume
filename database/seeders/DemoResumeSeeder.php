<?php

namespace Database\Seeders;

use App\Enums\PostCategory;
use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumeSection;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Un CV demo (RO + EN + RU) pentru contul de candidat, ca editorul să aibă conținut de la început.
 * E public (cu datele de contact ascunse), ca pagina publică să poată fi văzută imediat.
 */
class DemoResumeSeeder extends Seeder
{
    public function run(User $user): void
    {
        $resume = Resume::factory()->for($user)->published('public')->create([
            'title' => 'CV Developer',
            'default_locale' => 'ro',
            'enabled_locales' => ['ro', 'en', 'ru'],
            'category' => PostCategory::IT,
            'visible_to_companies' => true,
        ]);

        $resume->personal()->create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'headline' => ['ro' => 'Dezvoltator PHP / Laravel', 'en' => 'PHP / Laravel developer', 'ru' => 'Разработчик PHP / Laravel'],
            'email' => $user->email,
            'phone' => '+373 69 000 000',
            'city' => 'Chișinău',
            'country' => 'Moldova',
            'links' => [['label' => 'GitHub', 'url' => 'https://github.com/vadikonline1/resume']],
        ]);

        $summary = $resume->addSection(ResumeSectionType::Summary);
        $experience = $resume->addSection(ResumeSectionType::Experience);
        $education = $resume->addSection(ResumeSectionType::Education);
        $languages = $resume->addSection(ResumeSectionType::Languages);
        $digital = $resume->addSection(ResumeSectionType::DigitalSkills);
        $resume->addSection(ResumeSectionType::Skills);

        $this->item($summary, [
            'description' => [
                'ro' => 'Dezvoltator web cu experiență în Laravel, PostgreSQL și Docker.',
                'en' => 'Web developer experienced with Laravel, PostgreSQL and Docker.',
                'ru' => 'Веб-разработчик с опытом работы с Laravel, PostgreSQL и Docker.',
            ],
        ]);

        $this->item($experience, [
            'title' => ['ro' => 'Dezvoltator backend', 'en' => 'Backend developer', 'ru' => 'Backend-разработчик'],
            'subtitle' => ['ro' => 'Demo Company SRL', 'en' => 'Demo Company SRL'],
            'location' => ['ro' => 'Chișinău, Moldova', 'en' => 'Chisinau, Moldova', 'ru' => 'Кишинёв, Молдова'],
            'description' => [
                'ro' => "API-uri REST pentru sisteme de vânzări.\nMigrare la Laravel 13.",
                'en' => "REST APIs for sales systems.\nUpgrade to Laravel 13.",
                'ru' => "REST API для систем продаж.\nПереход на Laravel 13.",
            ],
            'start_date' => '2021-03-01',
            'is_current' => true,
        ]);

        $this->item($education, [
            'title' => ['ro' => 'Licență în informatică', 'en' => 'Bachelor in computer science', 'ru' => 'Бакалавр информатики'],
            'subtitle' => ['ro' => 'Universitatea Tehnică a Moldovei', 'en' => 'Technical University of Moldova', 'ru' => 'Технический университет Молдовы'],
            'start_date' => '2016-09-01',
            'end_date' => '2020-06-01',
        ]);

        $this->item($languages, [
            'title' => ['ro' => 'Română', 'en' => 'Romanian', 'ru' => 'Румынский'],
            'meta' => ['native' => true],
        ]);

        $this->item($languages, [
            'title' => ['ro' => 'Engleză', 'en' => 'English', 'ru' => 'Английский'],
            'meta' => ['cefr' => ['listening' => 'C1', 'reading' => 'C1', 'spoken_interaction' => 'B2', 'spoken_production' => 'B2', 'writing' => 'B2']],
        ]);

        foreach (['PHP', 'Laravel', 'PostgreSQL', 'Docker'] as $skill) {
            $this->item($digital, [
                'title' => ['ro' => $skill],
                'meta' => ['level' => 'advanced'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(ResumeSection $section, array $attributes): void
    {
        $item = new ResumeItem;
        $item->section_id = $section->id;
        $item->position = (int) ResumeItem::where('section_id', $section->id)->max('position') + 1;

        foreach (['title', 'subtitle', 'location', 'description'] as $field) {
            if (isset($attributes[$field])) {
                $item->setTranslations($field, $attributes[$field]);
            }
        }

        $item->meta = $attributes['meta'] ?? null;
        $item->start_date = $attributes['start_date'] ?? null;
        $item->end_date = $attributes['end_date'] ?? null;
        $item->is_current = $attributes['is_current'] ?? false;
        $item->save();
    }
}
