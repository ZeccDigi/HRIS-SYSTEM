<?php

namespace App\Console\Commands;

use App\Services\SystemBackupService;
use Illuminate\Console\Command;

class RunSystemBackupCommand extends Command
{
    protected $signature = 'system:backup
        {--type=full : Backup type: full (database + files) or database}
        {--prune : Prune completed backups older than 30 days (keeps at least 5 latest)}';

    protected $description = 'Create a private HRIS system backup archive (database and optional uploaded files)';

    public function handle(SystemBackupService $service): int
    {
        $type = strtolower((string) $this->option('type'));
        if (! in_array($type, ['full', 'database'], true)) {
            $this->error('Invalid backup type. Use --type=full or --type=database.');

            return self::FAILURE;
        }

        $this->info("Creating {$type} system backup...");
        $backup = $service->create($type, 'scheduled', null, 'Automated scheduled backup');

        if ($backup->status !== 'completed') {
            $this->error('Backup failed: ' . ($backup->error_message ?: 'Unknown error'));

            return self::FAILURE;
        }

        $this->info("Backup created: {$backup->filename} ({$backup->humanSize()})");

        if ($this->option('prune')) {
            $pruned = $service->prune(30, 5);
            if ($pruned > 0) {
                $this->info("Pruned {$pruned} old backup(s) beyond 30-day retention.");
            }
        }

        return self::SUCCESS;
    }
}
