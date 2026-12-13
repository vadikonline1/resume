<?php

namespace Database\Factories;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            // Explicit, ca să meargă și cu evenimentele de model oprite (seeder cu WithoutModelEvents).
            'slug' => fn (array $attributes) => Company::uniqueSlug((string) $attributes['name']),
            'website' => fake()->url(),
            'email' => fake()->companyEmail(),
            'country' => 'Moldova',
            'city' => fake()->city(),
            'description' => fake()->paragraph(),
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => ['verified_at' => now()]);
    }

    /**
     * Compania cu un proprietar (utilizator cu rolul „companie”).
     */
    public function withOwner(?User $owner = null): static
    {
        return $this->afterCreating(function (Company $company) use ($owner): void {
            $owner ??= User::factory()->company()->create();
            $company->members()->attach($owner, ['role' => CompanyRole::Owner->value]);
        });
    }
}
