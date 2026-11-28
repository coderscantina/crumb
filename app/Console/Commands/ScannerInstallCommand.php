<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ScannerInstallation;
use Illuminate\Console\Command;

class ScannerInstallCommand extends Command
{
    protected $signature = 'scanner:install {name : What runs the worker, such as "ecs" or "github"} {--json : Print the token and secret as JSON}';

    protected $description = 'Let a scanner worker pull jobs: prints its token and signing secret once';

    public function handle(): int
    {
        $name = (string) $this->argument('name');

        if (ScannerInstallation::query()->where('name', $name)->exists()) {
            $this->components->error("A scanner installation named \"{$name}\" exists. Revoke it first with scanner:revoke.");

            return self::FAILURE;
        }

        [$installation, $token] = ScannerInstallation::issue($name);

        if ($this->option('json')) {
            $this->line((string) json_encode(['name' => $name, 'token' => $token, 'secret' => $installation->secret], JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->info("Scanner installation \"{$name}\" created. Neither value is shown again.");
        $this->components->twoColumnDetail('CRUMB_URL', rtrim((string) config('app.url'), '/'));
        $this->components->twoColumnDetail('CRUMB_SCANNER_TOKEN', $token);
        $this->components->twoColumnDetail('CRUMB_SCANNER_SECRET', $installation->secret);

        return self::SUCCESS;
    }
}
