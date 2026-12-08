<?php

namespace App\Services;

use App\Models\CtoRequest;
use App\Models\LeaveRequest;
use App\Models\LocatorSlip;
use App\Models\TravelOrder;
use Illuminate\Support\Facades\Schema;

class ApplicationExpirationService
{
    private static bool $ranThisRequest = false;

    /**
     * Mark incomplete/unrejected Leave, CTO (utilization only), Travel Authority,
     * and Locator Slip requests as expired once their applied date has passed.
     * COC earning claims (CtoRequest type = 'earn') are intentionally excluded.
     */
    public function expireOverdue(bool $force = false): int
    {
        // Temporarily disabled: keep pending/returned applications pending until re-enabled.
        return 0;

        /*
        if (self::$ranThisRequest && ! $force) {
            return 0;
        }
        self::$ranThisRequest = true;

        $today = now('Asia/Manila')->toDateString();
        $expiredCount = 0;
        $pendingStatuses = ['pending', 'returned'];

        if (Schema::hasTable('leave_requests')) {
            $expiredCount += LeaveRequest::query()
                ->whereIn('status', $pendingStatuses)
                ->where('is_monetization', false)
                ->where(function ($query) use ($today) {
                    $query->whereDate('end_date', '<', $today)
                        ->orWhere(function ($q) use ($today) {
                            $q->whereNull('end_date')->whereDate('start_date', '<', $today);
                        });
                })
                ->update(['status' => 'expired']);
        }

        if (Schema::hasTable('cto_requests')) {
            $expiredCount += CtoRequest::query()
                ->where('type', 'use')
                ->whereIn('status', $pendingStatuses)
                ->where(function ($query) use ($today) {
                    $query->whereDate('date_end', '<', $today)
                        ->orWhere(function ($q) use ($today) {
                            $q->whereNull('date_end')->whereDate('date_start', '<', $today);
                        });
                })
                ->update(['status' => 'expired']);
        }

        if (Schema::hasTable('travel_orders')) {
            $expiredCount += TravelOrder::query()
                ->whereIn('status', $pendingStatuses)
                ->where(function ($query) use ($today) {
                    $query->whereDate('travel_date_end', '<', $today)
                        ->orWhere(function ($q) use ($today) {
                            $q->whereNull('travel_date_end')->whereDate('travel_date_start', '<', $today);
                        });
                })
                ->update(['status' => 'expired']);
        }

        if (Schema::hasTable('locator_slips')) {
            $expiredCount += LocatorSlip::query()
                ->whereIn('status', $pendingStatuses)
                ->whereDate('date_covered', '<', $today)
                ->update(['status' => 'expired']);
        }

        return $expiredCount;
        */
    }
}
