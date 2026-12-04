<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RetirementRecord extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'employee_id',
        'retirement_type',
        'retirement_date',
        'age_at_retirement',
        'years_in_service',
        'remarks',
        'recorded_by',
        'account_archive_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'retirement_date' => 'date',
            'age_at_retirement' => 'integer',
            'years_in_service' => 'integer',
            'account_archive_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
