<?php

namespace Database\Factories;

use App\Models\Resume;
use App\Models\ResumeView;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumeView>
 */
class ResumeViewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $at = now()->subMinutes(fake()->numberBetween(1, 600));

        return [
            'resume_id' => Resume::factory(),
            'kind' => ResumeView::KIND_PAGE,
            'viewed_at' => $at,
            'viewed_on' => $at->toDateString(),
            'locale' => 'ro',
            'visitor_hash' => hash('sha256', fake()->uuid()),
        ];
    }

    /**
     * Vizualizare dintr-o anumită zi (la prânz).
     */
    public function on(string $day): static
    {
        return $this->state(fn () => ['viewed_at' => $day.' 12:00:00', 'viewed_on' => $day]);
    }

    public function pdf(): static
    {
        return $this->state(['kind' => ResumeView::KIND_PDF]);
    }
}
