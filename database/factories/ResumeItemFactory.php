<?php

namespace Database\Factories;

use App\Models\ResumeItem;
use App\Models\ResumeSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumeItem>
 */
class ResumeItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => ResumeSection::factory(),
            'position' => 0,
            'title' => ['ro' => fake()->jobTitle()],
            'subtitle' => ['ro' => fake()->company()],
            'description' => ['ro' => fake()->sentence()],
            'start_date' => '2020-01-01',
            'end_date' => '2022-06-01',
            'is_current' => false,
        ];
    }
}
