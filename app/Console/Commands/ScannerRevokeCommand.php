<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ScannerInstallation;
use Illuminate\Console\Command;

class ScannerRevokeCommand extends Command
{
    protected $signature = 'scanner:revoke {name : The installation to revoke}';

    protected $description = 'Stop a scanner worker from pulling jobs and posting results';

    public function handle(): int
    {
        $deleted = ScannerInstallation::query()->where('name', (string) $this->argument('name'))->delete();

        if ($deleted === 0) {
            $this->components->error('No scanner installation has that name.');

            return self::FAILURE;
        }

        $this->components->info('Revoked. A scan it had claimed is handed out again once its claim times out.');

        return self::SUCCESS;
    }
}
