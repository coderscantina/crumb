<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Fetches DB-IP's free city database (CC BY 4.0, attribution in NOTICE) for
 * the region lookup. DB-IP publishes one file a month, early in the month;
 * before this month's is out, last month's is taken. The file is checked
 * with the reader before it replaces the one in use.
 */
class DownloadGeoDatabaseCommand extends Command
{
    protected $signature = 'geo:download {--month= : The month to fetch as YYYY-MM, default the current one}';

    protected $description = 'Download the DB-IP Lite city database the region lookup reads';

    private const string URL = 'https://download.db-ip.com/free/dbip-city-lite-%s.mmdb.gz';

    public function handle(): int
    {
        $target = (string) config('crumb.geo.database');
        $month = $this->option('month');
        $months = is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1
            ? [$month]
            : [now()->format('Y-m'), Carbon::now()->startOfMonth()->subMonth()->format('Y-m')];

        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0o755, true)) {
            $this->components->error("Cannot create the directory for {$target}.");

            return self::FAILURE;
        }

        $gzip = $target.'.download.gz';
        $fresh = $target.'.download';

        try {
            foreach ($months as $candidate) {
                $response = Http::timeout(300)->sink($gzip)->get(sprintf(self::URL, $candidate));

                if ($response->successful()) {
                    $this->unpack($gzip, $fresh);
                    $this->verify($fresh);
                    rename($fresh, $target);
                    $this->components->info("DB-IP Lite city database of {$candidate} is in {$target}.");

                    return self::SUCCESS;
                }
            }
        } catch (Throwable $e) {
            $this->components->error('The download failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            @unlink($gzip);
            @unlink($fresh);
        }

        $this->components->error('DB-IP has no city database for '.implode(' or ', $months).'.');

        return self::FAILURE;
    }

    private function unpack(string $gzip, string $to): void
    {
        $in = gzopen($gzip, 'rb');
        $out = fopen($to, 'wb');

        if ($in === false || $out === false) {
            throw new \RuntimeException('Cannot open the downloaded file.');
        }

        while (! gzeof($in)) {
            fwrite($out, (string) gzread($in, 1 << 20));
        }

        gzclose($in);
        fclose($out);
    }

    /** Opens the file and looks one address up, so a broken download never replaces a working file. */
    private function verify(string $path): void
    {
        $reader = new Reader($path);
        $reader->get('1.1.1.1');
        $reader->close();
    }
}
