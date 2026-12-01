<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveRetention extends Model
{
    protected $fillable = [
        'category',
        'record_id',
        'retention_policy',
        'review_date',
        'authorization_reference',
        'notes',
        'updated_by',
    ];

    protected $casts = [
        'review_date' => 'date',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
