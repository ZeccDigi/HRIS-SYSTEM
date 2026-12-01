<?php

namespace App\Services;

use App\Listeners\AuditLogListener;
use App\Models\CoreTimeRequest;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\CoreTimeRequestNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class CoreTimeRequestService
{
    public function validate(Request $request): array
    {
        $today = now('Asia/Manila')->toDateString();
        $data = $request->validate([
            'core_time_start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'core_time_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:core_time_start_date'],
            'core_time_schedule' => ['required', 'array:monday,tuesday,wednesday,thursday,friday'],
            'core_time_schedule.*' => ['array:am_start,am_end,pm_start,pm_end'],
            'core_time_schedule.*.am_start' => ['nullable', 'date_format:H:i', 'required_with:core_time_schedule.*.am_end'],
            'core_time_schedule.*.am_end' => ['nullable', 'date_format:H:i', 'required_with:core_time_schedule.*.am_start', 'after:core_time_schedule.*.am_start'],
            'core_time_schedule.*.pm_start' => ['nullable', 'date_format:H:i', 'required_with:core_time_schedule.*.pm_end'],
            'core_time_schedule.*.pm_end' => ['nullable', 'date_format:H:i', 'required_with:core_time_schedule.*.pm_start', 'after:core_time_schedule.*.pm_start'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $schedule = [];
        foreach ($data['core_time_schedule'] as $day => $slots) {
            $slots = array_filter($slots, fn ($time) => filled($time));
            if (!$slots) continue;
            if (isset($slots['am_end'], $slots['pm_start']) && $slots['am_end'] > $slots['pm_start']) {
                throw ValidationException::withMessages(['core_time_schedule' => ucfirst($day).': the afternoon session must start after the morning session ends.']);
            }
            $schedule[$day] = $slots;
        }
        if (!$schedule) throw ValidationException::withMessages(['core_time_schedule' => 'Enter at least one complete weekday session.']);
        return [...$data, 'core_time_schedule' => $schedule];
    }

    public function submit(Employee $employee, User $actor, array $data, ?CoreTimeRequest $existing = null): CoreTimeRequest
    {
        return DB::transaction(function () use ($employee, $actor, $data, $existing) {
            $locked = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->user_id === $actor->id && strtolower($locked->account_role) === 'employee', 403);
            if ($existing) {
                $record = CoreTimeRequest::whereKey($existing->id)->lockForUpdate()->firstOrFail();
                abort_unless($record->employee_id === $locked->id && $record->submitted_by === $actor->id, 403);
                if ($record->status !== 'pending') throw ValidationException::withMessages(['request' => 'This request has already been reviewed. Submit a new request instead.']);
                $record->update($data);
            } else {
                if (CoreTimeRequest::where('employee_id', $locked->id)->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['request' => 'You already have a pending core-time request. Edit that request instead.']);
                }
                $record = CoreTimeRequest::create([...$data, 'employee_id' => $locked->id, 'submitted_by' => $actor->id, 'status' => 'pending']);
            }
            AuditLogListener::logActivity($existing ? 'Update Core Time Request' : 'Submit Core Time Request', 'Core Time', 'Core-time request #'.$record->id, $actor);
            $reviewers = User::where('is_approved', true)->where('account_status', 'active')
                ->whereHas('employee', fn ($query) => $query->whereIn('account_role', ['admin', 'hrstaff']))->get();
            Notification::send($reviewers, new CoreTimeRequestNotification($record, $existing ? 'updated' : 'submitted'));
            return $record;
        });
    }

    public function review(CoreTimeRequest $request, User $actor, string $decision, ?string $remarks): void
    {
        abort_unless(in_array(strtolower($actor->role), ['admin', 'hrstaff'], true), 403);
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        if ($decision === 'rejected' && blank($remarks)) throw ValidationException::withMessages(['remarks' => 'Remarks are required when rejecting a core-time request.']);
        DB::transaction(function () use ($request, $actor, $decision, $remarks) {
            $employee = Employee::withTrashed()->whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
            $record = CoreTimeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_if($record->submitted_by === $actor->id || $employee->user_id === $actor->id, 403);
            if ($record->status !== 'pending') throw ValidationException::withMessages(['request' => 'This request has already been reviewed.']);
            $scheduleId = null;
            if ($decision === 'approved') {
                if ($employee->trashed() || !$employee->user?->is_approved
                    || ($employee->user->account_status ?? 'active') !== 'active'
                    || strtolower($employee->account_role) !== 'employee') {
                    throw ValidationException::withMessages(['request' => 'Only an active employee account can receive an approved core-time schedule.']);
                }
                if ($record->core_time_end_date->toDateString() < now('Asia/Manila')->toDateString()) {
                    throw ValidationException::withMessages(['request' => 'This effective period has ended. Ask the employee to submit a new request.']);
                }
                app(CoreTimeHistoryService::class)->assign($employee, [
                    'core_time_start_date' => $record->core_time_start_date->toDateString(),
                    'core_time_end_date' => $record->core_time_end_date->toDateString(),
                    'core_time_schedule' => $record->core_time_schedule,
                ]);
                $scheduleId = $employee->coreTimeSchedules()->latest('id')->value('id');
            }
            $record->update(['status' => $decision, 'remarks' => $remarks, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'schedule_id' => $scheduleId]);
            AuditLogListener::logActivity($decision === 'approved' ? 'Approve Core Time Request' : 'Reject Core Time Request', 'Core Time', 'Core-time request #'.$record->id, $actor);
            $record->submitter?->notify(new CoreTimeRequestNotification($record, $decision));
        });
    }
}
