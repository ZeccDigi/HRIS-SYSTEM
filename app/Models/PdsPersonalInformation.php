<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PdsPersonalInformation extends Model
{
    use HasFactory;

    protected $table = 'pds_personal_information';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'gsis_id_no' => \App\Casts\SafeEncrypted::class,
            'pagibig_id_no' => \App\Casts\SafeEncrypted::class,
            'philhealth_no' => \App\Casts\SafeEncrypted::class,
            'sss_no' => \App\Casts\SafeEncrypted::class,
            'tin_no' => \App\Casts\SafeEncrypted::class,
            'umid_no' => \App\Casts\SafeEncrypted::class,
            'philsys_no' => \App\Casts\SafeEncrypted::class,
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
