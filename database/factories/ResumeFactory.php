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
     * CV vizibil pentru vizitatori, cu setările de confidențialitate date.
     *
     * @param  array<string, mixed>  $privacy
     */
    public function published(string $mode = 'public', array $privacy = []): static
    {
        return $this->state(fn () => [
            'privacy' => array_merge(Resume::defaultPrivacy(), ['mode' => $mode], $privacy),
            'is_published' => $mode !== 'private',
            'published_at' => $mode !== 'private' ? now() : null,
        ]);
    }

    /**
     * CV cu antet și secțiunile implicite.
     */
    public function initialized(): static
    {
        return $this->afterCreating(fn (Resume $resume) => $resume->initialize());
    }
}
