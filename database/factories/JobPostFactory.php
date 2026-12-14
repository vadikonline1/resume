<?php

namespace Database\Factories;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPost>
 */
class JobPostFactory extends Factory
{
    protected $model = JobPost::class;

    public function definition(): array
    {
        $title = fake()->jobTitle();

        return [
            'company_id' => Company::factory(),
            'source' => 'ui',
            'title' => ['ro' => $title, 'ru' => '', 'en' => $title],
            'description' => ['ro' => fake()->paragraphs(2, true), 'ru' => '', 'en' => fake()->paragraphs(2, true)],
            'location' => fake()->city(),
            'remote' => fake()->randomElement(JobRemote::cases()),
            'employment_type' => fake()->randomElement(EmploymentType::cases()),
            'salary_min' => null,
            'salary_max' => null,
            'currency' => null,
            'apply_url' => null,
            'apply_email' => fake()->companyEmail(),
            'status' => JobStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addDays(30),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => JobStatus::Draft, 'published_at' => null, 'expires_at' => null]);
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => JobStatus::Closed]);
    }

    public function rejected(string $note = 'Anunțul nu respectă regulile platformei.'): static
    {
        return $this->state(fn () => ['status' => JobStatus::Rejected, 'moderation_note' => $note]);
    }

    /** Publicat, dar termenul a trecut (comanda `jobs:expire` îl închide). */
    public function expired(): static
    {
        return $this->state(fn () => ['status' => JobStatus::Published, 'expires_at' => now()->subDay()]);
    }

    public function withSalary(int $min, int $max, string $currency = 'EUR'): static
    {
        return $this->state(fn () => ['salary_min' => $min, 'salary_max' => $max, 'currency' => $currency]);
    }
}
