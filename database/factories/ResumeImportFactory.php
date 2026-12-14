<?php

namespace Database\Factories;

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use App\Models\ResumeImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumeImport>
 */
class ResumeImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'source' => ResumeImportSource::Pdf,
            'status' => ResumeImportStatus::Review,
            'original_name' => 'cv.pdf',
            'extractor' => 'heuristic',
            'detected_locale' => 'en',
            'extracted_text' => "Jane Doe\nExperience\nDeveloper",
            'draft' => [
                'locale' => 'en',
                'personal' => ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com'],
                'sections' => [
                    ['type' => 'summary', 'items' => [['description' => 'Backend developer.']]],
                    ['type' => 'experience', 'items' => [
                        ['title' => 'Developer', 'subtitle' => 'Acme', 'location' => 'Chisinau', 'start' => '2020-03', 'current' => true, 'description' => 'APIs'],
                    ]],
                    ['type' => 'languages', 'items' => [
                        ['title' => 'English', 'cefr' => 'B2'],
                        ['title' => 'Romanian', 'native' => true],
                    ]],
                    ['type' => 'skills', 'items' => [['title' => 'PHP'], ['title' => 'SQL']]],
                ],
            ],
            'warnings' => [],
            'expires_at' => now()->addDay(),
        ];
    }

    public function processing(): static
    {
        return $this->state(['status' => ResumeImportStatus::Processing, 'draft' => null, 'extracted_text' => null]);
    }
}
