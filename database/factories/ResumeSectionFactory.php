<?php

namespace Database\Factories;

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumeSection>
 */
class ResumeSectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'resume_id' => Resume::factory(),
            'type' => ResumeSectionType::Experience,
            'position' => 0,
            'is_visible' => true,
        ];
    }
}
