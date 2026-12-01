<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class SystemBackup extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'filename',
        'disk',
        'type',
        'trigger',
        'status',
        'size_bytes',
        'sha256',
        'tables_count',
        'files_count',
        'notes',
        'error_message',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'tables_count' => 'integer',
            'files_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk ?: 'backups')->exists($this->filename);
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size_bytes;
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
