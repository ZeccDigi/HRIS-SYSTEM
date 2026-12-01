<?php

namespace App\Services;

use App\Models\CtoRequest;
use App\Models\LeaveRequest;
use App\Models\LocatorSlip;
use App\Models\TravelOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PersonalArchiveService
{
    public function categories(User $user): array
    {
        $role = strtolower(str_replace(' ', '', $user->role));

        return match ($role) {
            'chief' => ['leave' => 'Leave Applications', 'cto' => 'CTO Requests', 'travel-orders' => 'Travel Authorities / TAR', 'locator-slips' => 'Locator Slips'],
            'regionaldirector' => ['leave' => 'Leave Applications', 'travel-orders' => 'Travel Authorities / TAR', 'cto' => 'CTO Requests'],
            'recordofficer' => ['travel-orders' => 'Travel Authorities'],
            default => [],
        };
    }

    public function exclude($query, string $category, ?User $user = null)
    {
        $user ??= auth()->user();
        if (! $user || ! isset($this->categories($user)[$category])) {
            return $query;
        }

        return $query->whereNotIn($query->getModel()->qualifyColumn('id'), DB::table('personal_archives')->where('user_id', $user->id)->where('category', $category)->select('record_id'));
    }

    public function accessibleQuery(User $user, string $category)
    {
        abort_unless(isset($this->categories($user)[$category]), 403);
        $model = match ($category) {
            'leave' => LeaveRequest::class, 'cto' => CtoRequest::class,
            'travel-orders' => TravelOrder::class, 'locator-slips' => LocatorSlip::class,
        };
        $query = $model::query()->with('employee');
        if ($category === 'leave') {
            $query->with('leaveType');
        }
        if ($category === 'cto') {
            $query->where(fn ($q) => $q->whereNull('credit_source')->orWhere('credit_source', '!=', 'hr_direct'));
        }
        if (strtolower($user->role) === 'chief') {
            $division = trim((string) $user->employee?->division);
            if ($division === '') {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('employee', fn ($q) => $q->where('division', $division));
            }
        }

        return $query;
    }
}
