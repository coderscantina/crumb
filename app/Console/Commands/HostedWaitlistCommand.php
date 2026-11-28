<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Signup;
use Illuminate\Console\Command;

/** Hosted crumb: who is waiting for an invite, oldest first. */
class HostedWaitlistCommand extends Command
{
    protected $signature = 'hosted:waitlist {--all : Also list invited and completed signups}';

    protected $description = 'Hosted crumb: list the waitlist';

    public function handle(): int
    {
        $signups = Signup::query()
            ->when(! $this->option('all'), fn ($query) => $query->whereNull('invited_at'))
            ->oldest()
            ->get();

        $this->table(
            ['Email', 'Name', 'Agency', 'Note', 'Joined', 'State'],
            $signups->map(fn (Signup $signup): array => [
                $signup->email,
                $signup->name,
                $signup->agency,
                mb_strimwidth((string) $signup->note, 0, 60, '…'),
                $signup->created_at?->toDateString(),
                match (true) {
                    $signup->completed_at !== null => 'team created',
                    $signup->invited_at !== null => 'invited',
                    default => 'waiting',
                },
            ])->all(),
        );

        return self::SUCCESS;
    }
}
