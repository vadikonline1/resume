<?php

namespace Database\Factories;

use App\Models\Resume;
use App\Models\ResumePersonal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumePersonal>
 */
class ResumePersonalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'resume_id' => Resume::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'headline' => ['ro' => fake()->jobTitle()],
            'email' => fake()->safeEmail(),
            'phone' => '+373 69 123 456',
            'city' => fake()->city(),
            'country' => 'Moldova',
        ];
    }
}
