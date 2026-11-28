<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Hosted\InviteSignup;
use App\Support\Hosted;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * The operator's approval on hosted crumb: invites a waitlist entry, or any
 * address, to create a team of its own (decision 0013, docs/hosted.md).
 */
class HostedInviteCommand extends Command
{
    protected $signature = 'hosted:invite {email : The address to invite} {--agency= : Suggested team name, kept from the waitlist entry when left out}';

    protected $description = 'Hosted crumb: mail a signup link that creates a new team';

    public function handle(InviteSignup $invite): int
    {
        if (! Hosted::enabled()) {
            $this->components->error('CRUMB_HOSTED is off: teams join by invite from an existing team instead.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error("{$email} is not an email address.");

            return self::FAILURE;
        }

        try {
            $signup = $invite->execute($email, $this->option('agency') !== null ? (string) $this->option('agency') : null);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Invited {$signup->email}; the link is valid until {$signup->expires_at?->toDateString()}.");

        return self::SUCCESS;
    }
}
