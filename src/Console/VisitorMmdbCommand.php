<?php

namespace FNP\ElVisitor\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use Throwable;

class VisitorMmdbCommand extends Command
{
    protected $signature = 'visitor:mmdb';

    protected $description = 'Download the configured local IP databases';

    public function handle(): int
    {
        $folder = config('visitor.database_path');
        $failed = 0;

        File::ensureDirectoryExists($folder);

        foreach (config('visitor.databases', []) as $file => $database) {
            if (empty($database['url'])) {
                $this->line("Skipping {$file}: no url configured");

                continue;
            }

            $this->line("Downloading {$file}");

            try {
                $this->download($database['url'], $folder . '/' . $file);
            } catch (Throwable $e) {
                $failed++;
                $this->error("Could not update {$file}, any existing file was kept: {$e->getMessage()}");
            }
        }

        if ($failed > 0) {
            $this->error("{$failed} database(s) could not be updated.");

            return self::FAILURE;
        }

        $this->info('All databases updated.');

        return self::SUCCESS;
    }

    protected function download(string $url, string $target): void
    {
        $temporary = $target . '.' . uniqid() . '.download';

        try {
            Http::sink($temporary)
                ->connectTimeout(15)
                ->timeout(600)
                ->retry(3, 1000)
                ->get($url)
                ->throw();

            // Throws when the file is truncated or is not an MMDB database
            (new Reader($temporary))->close();

            // Only replace the previous database once the new one is known to be good
            File::move($temporary, $target);
        } finally {
            File::delete($temporary);
        }
    }
}
