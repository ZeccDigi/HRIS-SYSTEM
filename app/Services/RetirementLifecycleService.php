<?php

namespace App\Services;

use App\Listeners\AuditLogListener;
use App\Models\Employee;
use App\Models\RetirementRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RetirementLifecycleService
{
    public const GRACE_DAYS = 7;

    /**
     * Compute when a retired employee's account should be disabled and archived.
     */
    public function computeArchiveAt(Carbon $retirementDate): Carbon
    {
        $today = now('Asia/Manila')->startOfDay();
        $base = $retirementDate->copy()->timezone('Asia/Manila')->startOfDay();

        if ($base->lt($today)) {
            $base = $today;
        }

        return $base->addDays(self::GRACE_DAYS);
    }

    /**
     * Disable accounts and archive employees whose 7-day retirement grace period has elapsed.
     * Retirement records remain intact for historical tracking and reporting.
     */
    public function processDueArchives(?int $onlyEmployeeId = null): int
    {
        if (! Schema::hasTable('retirement_records')
            || ! Schema::hasColumn('retirement_records', 'account_archive_at')
            || ! Schema::hasColumn('retirement_records', 'archived_at')) {
            return 0;
        }

        $now = now('Asia/Manila');

        $query = RetirementRecord::query()
            ->whereNull('archived_at')
            ->whereNotNull('account_archive_at')
            ->where('account_archive_at', '<=', $now)
            ->with(['employee' => fn ($q) => $q->withTrashed()->with('user')]);

        if ($onlyEmployeeId !== null) {
            $query->where('employee_id', $onlyEmployeeId);
        }

        $dueRecords = $query->get();
        $processed = 0;

        foreach ($dueRecords as $record) {
            $employee = $record->employee;

            DB::transaction(function () use ($record, $employee, $now) {
                if ($employee instanceof Employee) {
                    if ($employee->user && $employee->user->account_status !== 'disabled') {
                        $employee->user->update(['account_status' => 'disabled']);
                    }

                    if (! $employee->trashed()) {
                        $employee->delete();
                    }
                }

                $record->forceFill(['archived_at' => $now])->save();
            });

            if ($employee instanceof Employee) {
                $employeeName = trim(($employee->firstname ?? '').' '.($employee->lastname ?? ''));
                AuditLogListener::logActivity(
                    'Auto-Archive Retired Employee',
                    'Employees',
                    "Disabled login access and archived {$employeeName} after the 7-day retirement grace period.",
                    null
                );
            }

            $processed++;
        }

        return $processed;
    }
}
