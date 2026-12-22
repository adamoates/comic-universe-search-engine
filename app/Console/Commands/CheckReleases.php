<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ReleaseCheckerService;
use Illuminate\Console\Command;

/**
 * Daily release check: runs ReleaseCheckerService over every user (or
 * just one with --user) and reports how many notifications were created.
 */
class CheckReleases extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'releases:check {--user= : Only check this user id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check tracked items for new releases and create notifications';

    public function handle(ReleaseCheckerService $checker): int
    {
        if ($userId = $this->option('user')) {
            $user = User::find($userId);

            if (! $user) {
                $this->error("User {$userId} not found.");

                return self::FAILURE;
            }

            $created = $checker->checkForUser($user)->count();
        } else {
            $created = $checker->checkAllUsers();
        }

        $this->line("Created {$created} notification(s).");

        return self::SUCCESS;
    }
}
