<?php

namespace Database\Factories;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Resume>
 */
class ResumeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->jobTitle(),
            // Explicit, ca să meargă și cu evenimentele de model oprite (seeder cu WithoutModelEvents).
            'slug' => fn () => Resume::uniqueSlug(fake()->name()),
            'template_key' => 'europass',
            'default_locale' => 'ro',
            'enabled_locales' => ['ro'],
            'privacy' => Resume::defaultPrivacy(),
        ];
    }

    /**
     * CV cu antet și secțiunile implicite.
     */
    public function initialized(): static
    {
        return $this->afterCreating(fn (Resume $resume) => $resume->initialize());
    }
}
