<?php

namespace App\Services;

use App\Models\SystemBackup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

class SystemBackupService
{
    public const DISK = 'backups';

    public function create(
        string $type = 'full',
        string $trigger = 'manual',
        ?User $user = null,
        ?string $notes = null
    ): SystemBackup {
        $type = in_array($type, ['database', 'full'], true) ? $type : 'full';
        $trigger = in_array($trigger, ['manual', 'scheduled'], true) ? $trigger : 'manual';

        $timestamp = now('Asia/Manila')->format('Y-m-d_His');
        $filename = "hris-{$type}-{$timestamp}.zip";
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory('');
        $zipPath = $disk->path($filename);

        $tempSqlPath = null;
        $tablesCount = 0;
        $filesCount = 0;

        try {
            if (! class_exists(ZipArchive::class)) {
                throw new RuntimeException('PHP ZipArchive extension is required to create backups.');
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create backup archive on disk.');
            }

            // 1. Export database (SQLite file copy or pure-PHP SQL dump for MySQL/MariaDB)
            $connection = config('database.default');
            $driver = (string) config("database.connections.{$connection}.driver", 'mysql');

            if ($driver === 'sqlite') {
                $dbPath = (string) config("database.connections.{$connection}.database");
                if ($dbPath !== '' && is_file($dbPath)) {
                    $zip->addFile($dbPath, 'database/database.sqlite');
                    $tablesCount = count(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"));
                }
            } else {
                $tempSqlPath = tempnam(sys_get_temp_dir(), 'hris_sql_');
                if ($tempSqlPath === false) {
                    throw new RuntimeException('Unable to allocate temporary file for database dump.');
                }
                $tablesCount = $driver === 'pgsql'
                    ? $this->writePgsqlDump($tempSqlPath, $connection)
                    : $this->writeMysqlDump($tempSqlPath, $connection);
                $zip->addFile($tempSqlPath, 'database/dump.sql');
            }

            // 2. Include uploaded documents, signatures, and public uploads for full backups
            if ($type === 'full') {
                $directories = [
                    'files/documents' => storage_path('app/private/documents'),
                    'files/signatures' => storage_path('app/private/signatures'),
                    'files/uploads' => public_path('uploads'),
                ];

                foreach ($directories as $zipPrefix => $sourceDir) {
                    $filesCount += $this->addDirectoryToZip($zip, $sourceDir, $zipPrefix);
                }
            }

            // 3. Add manifest.json
            $manifest = [
                'application' => config('app.name', 'HRIS'),
                'backup_type' => $type,
                'trigger' => $trigger,
                'created_at' => now('Asia/Manila')->toIso8601String(),
                'created_by' => $user?->name ?? 'System Scheduler',
                'database_driver' => $driver,
                'tables_count' => $tablesCount,
                'files_count' => $filesCount,
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'notes' => $notes,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            $zip->close();

            if ($tempSqlPath && is_file($tempSqlPath)) {
                @unlink($tempSqlPath);
            }

            $sizeBytes = is_file($zipPath) ? (int) filesize($zipPath) : 0;
            $sha256 = is_file($zipPath) ? (hash_file('sha256', $zipPath) ?: null) : null;

            return SystemBackup::create([
                'filename' => $filename,
                'disk' => self::DISK,
                'type' => $type,
                'trigger' => $trigger,
                'status' => 'completed',
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'tables_count' => $tablesCount,
                'files_count' => $filesCount,
                'notes' => $notes,
                'created_by' => $user?->id,
            ]);
        } catch (Throwable $e) {
            if (isset($zip) && $zip instanceof ZipArchive) {
                @$zip->close();
            }
            if ($tempSqlPath && is_file($tempSqlPath)) {
                @unlink($tempSqlPath);
            }
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }

            return SystemBackup::create([
                'filename' => $filename,
                'disk' => self::DISK,
                'type' => $type,
                'trigger' => $trigger,
                'status' => 'failed',
                'size_bytes' => 0,
                'tables_count' => $tablesCount,
                'files_count' => $filesCount,
                'notes' => $notes,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'created_by' => $user?->id,
            ]);
        }
    }

    public function verify(SystemBackup $backup): array
    {
        $disk = Storage::disk($backup->disk ?: self::DISK);
        if (! $disk->exists($backup->filename)) {
            return ['ok' => false, 'message' => 'Backup archive file is missing from storage.'];
        }

        $path = $disk->path($backup->filename);
        $actualHash = hash_file('sha256', $path);
        if ($backup->sha256 && ! hash_equals($backup->sha256, (string) $actualHash)) {
            return ['ok' => false, 'message' => 'SHA-256 checksum mismatch! File may be corrupted or modified.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
            return ['ok' => false, 'message' => 'ZIP archive failed integrity check.'];
        }
        $zip->close();

        return ['ok' => true, 'message' => 'Backup archive verified intact (SHA-256 checksum matches).'];
    }

    public function delete(SystemBackup $backup): void
    {
        $disk = Storage::disk($backup->disk ?: self::DISK);
        if ($disk->exists($backup->filename)) {
            $disk->delete($backup->filename);
        }
        $backup->delete();
    }

    public function prune(int $retentionDays = 30, int $keepMinimum = 5): int
    {
        $completed = SystemBackup::query()
            ->where('status', 'completed')
            ->latest('id')
            ->get();

        $cutoff = now()->subDays($retentionDays);
        $deleted = 0;

        foreach ($completed as $index => $backup) {
            if ($index < $keepMinimum) {
                continue;
            }
            if ($backup->created_at && $backup->created_at->lt($cutoff)) {
                $this->delete($backup);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function writeMysqlDump(string $outputPath, string $connection): int
    {
        $pdo = DB::connection($connection)->getPdo();
        $handle = fopen($outputPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary SQL dump file for writing.');
        }

        try {
            fwrite($handle, "-- HRIS System Database Backup\n");
            fwrite($handle, '-- Generated at: ' . now('Asia/Manila')->toDateTimeString() . "\n\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n");
            fwrite($handle, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(\PDO::FETCH_NUM);
            $count = 0;

            foreach ($tables as $tableRow) {
                $table = (string) $tableRow[0];
                $quotedTable = '`' . str_replace('`', '``', $table) . '`';

                $createRow = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(\PDO::FETCH_NUM);
                if (! $createRow || empty($createRow[1])) {
                    continue;
                }

                $count++;
                fwrite($handle, "-- Table structure for {$quotedTable}\n");
                fwrite($handle, "DROP TABLE IF EXISTS {$quotedTable};\n");
                fwrite($handle, $createRow[1] . ";\n\n");

                $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
                $batch = [];
                $columnList = null;

                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    if ($columnList === null) {
                        $columnList = implode(', ', array_map(
                            fn ($col) => '`' . str_replace('`', '``', (string) $col) . '`',
                            array_keys($row)
                        ));
                    }

                    $values = array_map(function ($val) use ($pdo) {
                        if ($val === null) {
                            return 'NULL';
                        }

                        return $pdo->quote((string) $val);
                    }, array_values($row));

                    $batch[] = '(' . implode(', ', $values) . ')';

                    if (count($batch) >= 200) {
                        fwrite($handle, "INSERT INTO {$quotedTable} ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                }

                if (! empty($batch) && $columnList !== null) {
                    fwrite($handle, "INSERT INTO {$quotedTable} ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
                }

                fwrite($handle, "\n");
            }

            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");

            return $count;
        } finally {
            fclose($handle);
        }
    }

    private function writePgsqlDump(string $outputPath, string $connection): int
    {
        $pdo = DB::connection($connection)->getPdo();
        $handle = fopen($outputPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary SQL dump file for writing.');
        }

        try {
            fwrite($handle, "-- HRIS System PostgreSQL Database Backup\n");
            fwrite($handle, '-- Generated at: ' . now('Asia/Manila')->toDateTimeString() . "\n\n");
            fwrite($handle, "BEGIN;\n\n");

            $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")->fetchAll(\PDO::FETCH_COLUMN);
            $count = 0;

            foreach ($tables as $table) {
                $table = (string) $table;
                $quotedTable = '"' . str_replace('"', '""', $table) . '"';
                $count++;

                fwrite($handle, "-- Data for table {$quotedTable}\n");
                $stmt = $pdo->query("SELECT * FROM {$quotedTable}");
                $batch = [];
                $columnList = null;

                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    if ($columnList === null) {
                        $columnList = implode(', ', array_map(
                            fn ($col) => '"' . str_replace('"', '""', (string) $col) . '"',
                            array_keys($row)
                        ));
                    }

                    $values = array_map(function ($val) use ($pdo) {
                        if ($val === null) {
                            return 'NULL';
                        }
                        if (is_bool($val)) {
                            return $val ? 'TRUE' : 'FALSE';
                        }

                        return $pdo->quote((string) $val);
                    }, array_values($row));

                    $batch[] = '(' . implode(', ', $values) . ')';

                    if (count($batch) >= 200) {
                        fwrite($handle, "INSERT INTO {$quotedTable} ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                }

                if (! empty($batch) && $columnList !== null) {
                    fwrite($handle, "INSERT INTO {$quotedTable} ({$columnList}) VALUES\n" . implode(",\n", $batch) . ";\n");
                }

                fwrite($handle, "\n");
            }

            fwrite($handle, "COMMIT;\n");

            return $count;
        } finally {
            fclose($handle);
        }
    }

    private function addDirectoryToZip(ZipArchive $zip, string $sourceDir, string $zipPrefix): int
    {
        if (! File::isDirectory($sourceDir)) {
            return 0;
        }

        $realBase = realpath($sourceDir);
        if ($realBase === false) {
            return 0;
        }

        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realBase, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $filePath = $file->getRealPath();
            if ($filePath === false) {
                continue;
            }
            $relative = ltrim(str_replace(['\\', $realBase], ['/', ''], $filePath), '/');
            $zip->addFile($filePath, $zipPrefix . '/' . $relative);
            $count++;
        }

        return $count;
    }
}
