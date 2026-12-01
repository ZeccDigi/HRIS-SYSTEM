<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Models\SystemBackup;
use App\Services\SystemBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BackupController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [5, 10, 20, 50], true) ? $perPage : 10;

        $tableReady = Schema::hasTable('system_backups');

        if (! $tableReady) {
            return view('backups.index', [
                'tableReady' => false,
                'backups' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage),
                'perPage' => $perPage,
                'stats' => [
                    'last_backup' => null,
                    'total_completed' => 0,
                    'total_failed' => 0,
                    'total_size' => '0 B',
                ],
            ]);
        }

        $backups = SystemBackup::query()
            ->with('creator')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $lastBackup = SystemBackup::query()->where('status', 'completed')->latest('id')->first();
        $totalCompleted = SystemBackup::query()->where('status', 'completed')->count();
        $totalFailed = SystemBackup::query()->where('status', 'failed')->count();
        $totalBytes = (int) SystemBackup::query()->where('status', 'completed')->sum('size_bytes');

        return view('backups.index', [
            'tableReady' => true,
            'backups' => $backups,
            'perPage' => $perPage,
            'stats' => [
                'last_backup' => $lastBackup,
                'total_completed' => $totalCompleted,
                'total_failed' => $totalFailed,
                'total_size' => $this->formatBytes($totalBytes),
            ],
        ]);
    }

    public function store(Request $request, SystemBackupService $service): RedirectResponse
    {
        if (! Schema::hasTable('system_backups')) {
            return redirect()->route('backups.index')->with('error', 'Please run php artisan migrate before creating backups.');
        }

        $validated = $request->validate([
            'type' => ['required', 'in:full,database'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        set_time_limit(300);

        $backup = $service->create(
            $validated['type'],
            'manual',
            $request->user(),
            trim((string) ($validated['notes'] ?? '')) ?: null
        );

        AuditLogListener::logActivity(
            'Create System Backup',
            'System Backups',
            "Created {$backup->type} backup {$backup->filename} ({$backup->status}, {$backup->humanSize()}).",
            $request->user()
        );

        if ($backup->status !== 'completed') {
            return redirect()->route('backups.index')
                ->with('error', 'Backup failed: ' . ($backup->error_message ?: 'Unknown error.'));
        }

        return redirect()->route('backups.index')
            ->with('success', "Backup {$backup->filename} ({$backup->humanSize()}) created successfully.");
    }

    public function download(Request $request, SystemBackup $backup)
    {
        $disk = Storage::disk($backup->disk ?: SystemBackupService::DISK);
        abort_unless($backup->status === 'completed' && $disk->exists($backup->filename), 404);

        AuditLogListener::logActivity(
            'Download System Backup',
            'System Backups',
            "Downloaded backup archive {$backup->filename}.",
            $request->user()
        );

        return $disk->download($backup->filename, $backup->filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, SystemBackup $backup, SystemBackupService $service): RedirectResponse
    {
        $result = $service->verify($backup);

        AuditLogListener::logActivity(
            'Verify System Backup',
            'System Backups',
            "Verified {$backup->filename}: " . ($result['ok'] ? 'OK' : 'FAILED'),
            $request->user()
        );

        return redirect()->route('backups.index')
            ->with($result['ok'] ? 'success' : 'error', "{$backup->filename}: {$result['message']}");
    }

    public function destroy(Request $request, SystemBackup $backup): RedirectResponse
    {
        $filename = $backup->filename;
        $backup->delete();

        AuditLogListener::logActivity(
            'Archive System Backup',
            'System Backups',
            "Archived backup {$filename}.",
            $request->user()
        );

        return redirect()->route('backups.index')
            ->with('success', "Backup {$filename} moved to Archive.");
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;
        foreach ($units as $unit) {
            if ($value < 1024 || $unit === 'TB') {
                return number_format($value, 2) . ' ' . $unit;
            }
            $value /= 1024;
        }

        return $bytes . ' B';
    }
}
