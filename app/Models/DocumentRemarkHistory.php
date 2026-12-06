<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentRemarkHistory extends Model
{
    protected $fillable = [
        'employee_id',
        'document_type',
        'record_year',
        'section_name',
        'action',
        'remarks',
        'reviewed_by_id',
    ];

    protected function casts(): array
    {
        return [
            'record_year' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
