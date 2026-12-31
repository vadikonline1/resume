<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Contul de administrator global din ADMIN_* (sare peste dacă ADMIN_EMAIL lipsește).
        Artisan::call('app:ensure-admin');

        // Cont demo de candidat (persoană).
        $person = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Un CV demo pentru candidat (RO + EN).
        $this->callWith(DemoResumeSeeder::class, ['user' => $person]);

        // Cont demo de companie, proprietar al companiei „Demo Company”.
        $companyUser = User::factory()->company()->create([
            'name' => 'Company User',
            'email' => 'company@example.com',
        ]);

        $company = Company::factory()->withOwner($companyUser)->verified()->create([
            'name' => 'Demo Company',
            'legal_name' => 'Demo Company SRL',
            'city' => 'Chișinău',
        ]);

        // Anunțuri demo ale companiei (două publicate, o ciornă).
        $this->callWith(DemoJobPostSeeder::class, ['company' => $company]);

        // O candidatură și o conversație demo, ca ambele părți să aibă ce urmări.
        $this->callWith(DemoApplicationSeeder::class, ['candidate' => $person, 'company' => $company]);
    }
}
