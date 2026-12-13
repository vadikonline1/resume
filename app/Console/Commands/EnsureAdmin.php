<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class EnsureAdmin extends Command
{
    protected $signature = 'app:ensure-admin
        {--reset-password : Setează din nou parola din ADMIN_PASSWORD pentru un cont existent}';

    protected $description = 'Creează sau actualizează contul de administrator global din ADMIN_NAME / ADMIN_EMAIL / ADMIN_PASSWORD';

    public function handle(): int
    {
        $name = (string) config('admin.name');
        $email = config('admin.email');
        $password = config('admin.password');

        if (blank($email)) {
            $this->components->warn('ADMIN_EMAIL nu este setat: contul de administrator nu a fost creat.');

            return self::SUCCESS;
        }

        $email = strtolower(trim((string) $email));

        if (Validator::make(['email' => $email], ['email' => 'email'])->fails()) {
            $this->components->error("ADMIN_EMAIL nu este o adresă validă: {$email}");

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        $needsPassword = ! $user || $this->option('reset-password');

        if ($needsPassword && mb_strlen((string) $password) < 12) {
            $this->components->error('ADMIN_PASSWORD lipsește sau are mai puțin de 12 caractere.');

            return self::FAILURE;
        }

        if (! $user) {
            $user = new User(['name' => $name, 'email' => $email]);
            $user->forceFill(['email_verified_at' => now()]);
        }

        $user->role = UserRole::Admin;

        if ($needsPassword) {
            $user->password = $password;
        }

        $created = ! $user->exists;
        $user->save();

        $this->components->info($created
            ? "Contul de administrator {$email} a fost creat."
            : "Contul {$email} are rolul de administrator.".($needsPassword ? ' Parola a fost resetată.' : ''));

        return self::SUCCESS;
    }
}
