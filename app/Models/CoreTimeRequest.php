<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoreTimeRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'core_time_start_date' => 'date', 'core_time_end_date' => 'date',
            'core_time_schedule' => 'array', 'reviewed_at' => 'datetime',
        ];
    }

    public function getScheduleStateAttribute(): ?string
    {
        if ($this->status !== 'approved') return null;
        $superseded = static::where('employee_id', $this->employee_id)->where('status', 'approved')
            ->where('schedule_id', '>', $this->schedule_id ?? 0)->exists();
        return $superseded || $this->core_time_end_date->toDateString() < now('Asia/Manila')->toDateString()
            ? 'Inactive' : 'Active';
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function schedule()
    {
        return $this->belongsTo(EmployeeCoreTimeSchedule::class, 'schedule_id');
    }
}
