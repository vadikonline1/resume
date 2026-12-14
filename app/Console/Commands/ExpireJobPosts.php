<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\JobPost;
use Illuminate\Console\Command;

class ExpireJobPosts extends Command
{
    protected $signature = 'jobs:expire';

    protected $description = 'Închide anunțurile publicate al căror termen de valabilitate a trecut';

    public function handle(): int
    {
        $count = 0;

        // Pe rând, ca fiecare anunț să treacă prin modelul său (aceleași reguli ca la închidere manuală).
        JobPost::query()->expired()->each(function (JobPost $job) use (&$count): void {
            $job->update(['status' => JobStatus::Closed]);
            $count++;
        });

        $this->components->info("Anunțuri expirate închise: {$count}.");

        return self::SUCCESS;
    }
}
