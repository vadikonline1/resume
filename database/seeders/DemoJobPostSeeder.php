<?php

namespace Database\Seeders;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Models\Company;
use App\Models\JobPost;
use Illuminate\Database\Seeder;

/**
 * Două anunțuri publicate și o ciornă (trei în total) pentru compania demo (docs/PLAN.md Faza 12, seeder demo).
 */
class DemoJobPostSeeder extends Seeder
{
    public function run(Company $company): void
    {
        $this->job($company, [
            'ro' => 'Dezvoltator Laravel', 'ru' => 'Laravel-разработчик', 'en' => 'Laravel Developer',
        ], [
            'ro' => "Dezvoltăm platforme web în Laravel și Livewire. Căutăm un coleg care scrie cod curat, testează și aduce idei.\n\nCerințe: PHP 8.3+, Laravel, PostgreSQL sau MySQL, Git.",
            'ru' => "Мы разрабатываем веб-платформы на Laravel и Livewire. Ищем коллегу, который пишет чистый код и покрывает его тестами.\n\nТребования: PHP 8.3+, Laravel, PostgreSQL или MySQL, Git.",
            'en' => "We build web platforms with Laravel and Livewire. We are looking for a colleague who writes clean code and tests it.\n\nRequirements: PHP 8.3+, Laravel, PostgreSQL or MySQL, Git.",
        ], [
            'location' => 'Chișinău', 'remote' => JobRemote::Hybrid, 'employment_type' => EmploymentType::FullTime,
            'salary_min' => 2500, 'salary_max' => 4000, 'currency' => 'EUR',
            'apply_email' => 'jobs@example.com',
        ]);

        $this->job($company, [
            'ro' => 'Specialist marketing de conținut', 'en' => 'Content marketing specialist',
        ], [
            'ro' => 'Scriem articole și ghiduri despre cariera în IT, pentru candidați din Moldova și România.',
            'en' => 'We write articles and guides about careers in IT for candidates in Moldova and Romania.',
        ], [
            'location' => 'Moldova', 'remote' => JobRemote::Remote, 'employment_type' => EmploymentType::PartTime,
            'apply_url' => 'https://example.com/careers',
        ]);

        $this->job($company, [
            'ro' => 'Stagiu în design UX', 'en' => 'UX design internship',
        ], [
            'ro' => 'Lucrezi alături de echipa de produs la cercetarea utilizatorilor și prototipuri.',
            'en' => 'You work with the product team on user research and prototypes.',
        ], [
            'location' => 'Chișinău', 'remote' => JobRemote::Onsite, 'employment_type' => EmploymentType::Internship,
            'apply_email' => 'jobs@example.com',
        ], draft: true);
    }

    /**
     * @param  array<string, string>  $title
     * @param  array<string, string>  $description
     * @param  array<string, mixed>  $attributes
     */
    private function job(Company $company, array $title, array $description, array $attributes, bool $draft = false): void
    {
        $factory = $draft ? JobPost::factory()->draft() : JobPost::factory();

        $factory->for($company)->create([
            'title' => $title,
            'description' => $description,
            'remote' => $attributes['remote'],
            'employment_type' => $attributes['employment_type'],
            'location' => $attributes['location'],
            'salary_min' => $attributes['salary_min'] ?? null,
            'salary_max' => $attributes['salary_max'] ?? null,
            'currency' => $attributes['currency'] ?? null,
            'apply_url' => $attributes['apply_url'] ?? null,
            'apply_email' => $attributes['apply_email'] ?? null,
        ]);
    }
}
