<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeImportDraft extends Model
{
    protected $fillable = ['user_id', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
