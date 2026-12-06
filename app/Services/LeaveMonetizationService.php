<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveCreditTransaction;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\UtilityOption;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LeaveMonetizationService
{
    public const FACTOR = '0.0481927';

    public function defaultRulesFor(string $preset = 'regular', array $legacy = []): array
    {
        $isExceptional = strtolower($preset) === 'exceptional';

        return [
            'allowed_leave' => $isExceptional ? 'vl_sl_exhaust_vl' : 'vl_only',
            'factor' => (string) ($legacy['factor'] ?? self::FACTOR),
            'min_balance' => (float) ($isExceptional ? 0 : ($legacy['regular_min_balance'] ?? 15.0)),
            'min_days' => (float) ($isExceptional ? 1.0 : ($legacy['regular_min_days'] ?? 10.0)),
            'min_retained' => (float) ($isExceptional ? 0 : ($legacy['regular_min_retained'] ?? 5.0)),
            'max_annual' => (float) ($isExceptional ? 0 : ($legacy['regular_max_annual'] ?? 30.0)),
            'min_percent' => (float) ($isExceptional ? ($legacy['exceptional_min_percent'] ?? 50.0) : 0),
            'requires_attachment' => $isExceptional,
        ];
    }

    public function normalizeRules(?array $raw, string $fallbackPreset = 'regular', array $legacy = []): array
    {
        $inferredPreset = ($raw['rule_type'] ?? $fallbackPreset) === 'exceptional' ? 'exceptional' : 'regular';
        $defaults = $this->defaultRulesFor($inferredPreset, $legacy);

        $allowedLeave = (string) ($raw['allowed_leave'] ?? $defaults['allowed_leave']);
        if (! in_array($allowedLeave, ['vl_only', 'vl_sl_exhaust_vl', 'vl_or_sl'], true)) {
            $allowedLeave = $defaults['allowed_leave'];
        }

        return [
            'allowed_leave' => $allowedLeave,
            'factor' => (string) ($raw['factor'] ?? $defaults['factor']),
            'min_balance' => (float) ($raw['min_balance'] ?? $defaults['min_balance']),
            'min_days' => (float) ($raw['min_days'] ?? $defaults['min_days']),
            'min_retained' => (float) ($raw['min_retained'] ?? $defaults['min_retained']),
            'max_annual' => (float) ($raw['max_annual'] ?? $defaults['max_annual']),
            'min_percent' => (float) ($raw['min_percent'] ?? $defaults['min_percent']),
            'requires_attachment' => array_key_exists('requires_attachment', $raw ?? [])
                ? (bool) $raw['requires_attachment']
                : $defaults['requires_attachment'],
        ];
    }

    public function settings(): array
    {
        $defaults = [
            'factor' => self::FACTOR,
            'regular_label' => 'Regular Vacation Leave monetization',
            'exceptional_label' => 'Special VL / SL monetization',
            'regular_min_balance' => 15.0,
            'regular_min_days' => 10.0,
            'regular_min_retained' => 5.0,
            'regular_max_annual' => 30.0,
            'exceptional_min_percent' => 50.0,
        ];

        try {
            $stored = UtilityOption::query()
                ->where('group_key', 'monetization_settings')
                ->where('is_active', true)
                ->pluck('value', 'label')
                ->all();

            return [
                'factor' => (string) ($stored['factor'] ?? $defaults['factor']),
                'regular_label' => (string) ($stored['regular_label'] ?? $defaults['regular_label']),
                'exceptional_label' => (string) ($stored['exceptional_label'] ?? $defaults['exceptional_label']),
                'regular_min_balance' => (float) ($stored['regular_min_balance'] ?? $defaults['regular_min_balance']),
                'regular_min_days' => (float) ($stored['regular_min_days'] ?? $defaults['regular_min_days']),
                'regular_min_retained' => (float) ($stored['regular_min_retained'] ?? $defaults['regular_min_retained']),
                'regular_max_annual' => (float) ($stored['regular_max_annual'] ?? $defaults['regular_max_annual']),
                'exceptional_min_percent' => (float) ($stored['exceptional_min_percent'] ?? $defaults['exceptional_min_percent']),
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    public function options(bool $activeOnly = true): Collection
    {
        $legacy = $this->settings();

        try {
            $query = UtilityOption::query()
                ->where('group_key', 'monetization_bases')
                ->orderBy('sort_order')
                ->orderBy('label');

            if ($activeOnly) {
                $query->where('is_active', true);
            }

            return $query->get()->map(function (UtilityOption $option) use ($legacy) {
                $fallbackPreset = strtolower((string) $option->value) === 'exceptional' ? 'exceptional' : 'regular';
                $option->resolved_rules = $this->normalizeRules(
                    is_array($option->rules ?? null) ? $option->rules : null,
                    $fallbackPreset,
                    $legacy
                );

                return $option;
            });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    public function rulesForBasis(?string $basis): array
    {
        $key = trim((string) ($basis ?: 'regular'));
        $legacy = $this->settings();

        $option = $this->options(false)->first(
            fn (UtilityOption $opt) => strcasecmp((string) $opt->value, $key) === 0
        );

        if ($option) {
            return $option->resolved_rules;
        }

        $fallbackPreset = strtolower($key) === 'exceptional' ? 'exceptional' : 'regular';

        return $this->defaultRulesFor($fallbackPreset, $legacy);
    }

    public function requiresAttachment(?string $basis): bool
    {
        return (bool) ($this->rulesForBasis($basis)['requires_attachment'] ?? false);
    }

    public function factor(?string $basis = null): float
    {
        if ($basis !== null && $basis !== '') {
            return (float) ($this->rulesForBasis($basis)['factor'] ?? self::FACTOR);
        }

        return (float) ($this->settings()['factor'] ?? self::FACTOR);
    }

    public function amount(float $salary, float $days, ?string $basis = null): float
    {
        return round($salary * $days * $this->factor($basis), 2, PHP_ROUND_HALF_UP);
    }

    private function availableBalance(Employee $employee, LeaveType $type, int $year, ?int $exceptId): float
    {
        $name = strtolower(trim($type->name));
        if (! in_array($name, ['vacation leave', 'sick leave'], true)) {
            $this->fail('leave_type_id', 'Only Vacation Leave and Sick Leave credits can be monetized.');
        }

        app(LeaveCreditService::class)->ensureCredits($employee, $year, now());
        $credit = $employee->leaveCredits()->where('year', $year)->where('leave_type_id', $type->id)->first();
        $pending = $employee->leaveRequests()->where('status', 'pending')->whereKeyNot($exceptId ?? 0)
            ->where(fn ($query) => $query->whereYear('start_date', $year)->orWhere(fn ($q) => $q->where('is_monetization', true)->whereYear('date_filed', $year)))
            ->where(function ($query) use ($type, $name) {
                $query->where('leave_type_id', $type->id);
                if ($name === 'vacation leave') {
                    $query->orWhereHas('leaveType', fn ($q) => $q->where('name', 'Mandatory/Force Leave'));
                }
            })->get()->sum(fn ($request) => $request->duration);

        return max(0, (float) ($credit?->balance ?? 0) - $pending);
    }

    public function availability(Employee $employee, LeaveType $type, int $year, ?int $exceptId = null): array
    {
        if (! in_array(strtolower(trim($type->name)), ['vacation leave', 'sick leave'], true)) {
            return [];
        }

        $balance = $this->availableBalance($employee, $type, $year, $exceptId);
        $activeOptions = $this->options(true);
        $basisKeys = $activeOptions->pluck('value')->all();
        if (empty($basisKeys)) {
            $basisKeys = ['regular', 'exceptional'];
        }

        $allCredits = $employee->leaveCredits()->with('leaveType')->where('year', $year)->get();
        $vlTotal = (float) ($allCredits->first(fn ($row) => strtolower($row->leaveType?->name ?? '') === 'vacation leave')?->balance ?? 0);
        $slTotal = (float) ($allCredits->first(fn ($row) => strtolower($row->leaveType?->name ?? '') === 'sick leave')?->balance ?? 0);

        $result = [
            'balance' => $balance,
            'vl_balance' => $vlTotal,
            'combined_vl_sl' => round($vlTotal + $slTotal, 3),
            'options' => [],
        ];

        foreach ($basisKeys as $basis) {
            $rules = $this->rulesForBasis($basis);
            $annual = (float) $employee->leaveRequests()
                ->where('is_monetization', true)
                ->where('monetization_basis', $basis)
                ->whereIn('status', ['pending', 'approved'])
                ->whereYear('date_filed', $year)
                ->whereKeyNot($exceptId ?? 0)
                ->sum('monetization_days');

            $maximum = $balance - (float) $rules['min_retained'];
            if ((float) $rules['max_annual'] > 0) {
                $maximum = min($maximum, (float) $rules['max_annual'] - $annual);
            }
            $maximum = max(0, $maximum);

            try {
                $this->validateCredits($employee, $type, ['monetization_basis' => $basis, 'monetization_days' => $maximum], $year, $exceptId);
                $status = ['enabled' => true, 'reason' => '', 'rules' => $rules, 'annual_used' => $annual, 'max_days' => round($maximum, 3)];
            } catch (ValidationException $exception) {
                $status = ['enabled' => false, 'reason' => collect($exception->errors())->flatten()->first(), 'rules' => $rules, 'annual_used' => $annual, 'max_days' => round($maximum, 3)];
            }

            $result['options'][$basis] = $status;
            if (in_array($basis, ['regular', 'exceptional'], true)) {
                $result[$basis] = $status;
            }
        }

        return $result;
    }

    public function validateCredits(Employee $employee, LeaveType $type, array $data, int $year, ?int $exceptId = null): float
    {
        $name = strtolower(trim($type->name));
        $balance = $this->availableBalance($employee, $type, $year, $exceptId);
        $days = (float) ($data['monetization_days'] ?? 0);
        if ($days <= 0 || $days > $balance + 0.0001) {
            $this->fail('monetization_days', 'The requested days exceed the available credits after pending requests.');
        }

        $basis = trim((string) ($data['monetization_basis'] ?? 'regular'));
        if ($basis === '') {
            $this->fail('monetization_basis', 'Choose a monetization option.');
        }

        $rules = $this->rulesForBasis($basis);

        if ($rules['allowed_leave'] === 'vl_only' && $name !== 'vacation leave') {
            $this->fail('monetization_basis', 'This monetization option applies to Vacation Leave credits only.');
        }

        if ($rules['min_balance'] > 0 && $balance < $rules['min_balance']) {
            $this->fail('monetization_days', "This monetization option requires at least {$rules['min_balance']} available credits.");
        }

        if ($rules['min_days'] > 0 && $days < $rules['min_days']) {
            $this->fail('monetization_days', "This monetization option requires at least {$rules['min_days']} days requested.");
        }

        if ($rules['min_retained'] > 0 && ($balance - $days) < $rules['min_retained']) {
            $this->fail('monetization_days', "At least {$rules['min_retained']} credits must be retained after monetization.");
        }

        if ($rules['max_annual'] > 0) {
            $annual = $employee->leaveRequests()
                ->where('is_monetization', true)
                ->where('monetization_basis', $basis)
                ->whereIn('status', ['pending', 'approved'])
                ->whereYear('date_filed', $year)
                ->whereKeyNot($exceptId ?? 0)
                ->sum('monetization_days');
            if ($annual + $days > $rules['max_annual']) {
                $this->fail('monetization_days', "This monetization option cannot exceed {$rules['max_annual']} days in the filing year, including pending requests.");
            }
        }

        if ($rules['min_percent'] > 0 || $rules['allowed_leave'] === 'vl_sl_exhaust_vl') {
            $allCredits = $employee->leaveCredits()->with('leaveType')->where('year', $year)->get();
            $vl = (float) ($allCredits->first(fn ($row) => strtolower($row->leaveType?->name ?? '') === 'vacation leave')?->balance ?? 0);
            $sl = (float) ($allCredits->first(fn ($row) => strtolower($row->leaveType?->name ?? '') === 'sick leave')?->balance ?? 0);

            if ($rules['min_percent'] > 0) {
                $requiredRatio = $rules['min_percent'] / 100;
                if ($days + 0.0001 < ($vl + $sl) * $requiredRatio) {
                    $this->fail('monetization_days', "This monetization option must cover at least {$rules['min_percent']}% of accumulated VL and SL credits.");
                }
            }

            if ($rules['allowed_leave'] === 'vl_sl_exhaust_vl' && $name === 'sick leave' && $vl > 0.0001) {
                $this->fail('leave_type_id', 'Vacation Leave credits must be exhausted before monetizing Sick Leave.');
            }
        }

        return $balance;
    }

    public function post(LeaveRequest $request): void
    {
        if ($request->monetization_posted_at) {
            return;
        }
        $employee = Employee::whereKey($request->employee_id)->lockForUpdate()->firstOrFail();
        $year = Carbon::parse($request->date_filed)->year;
        if (! $request->monetization_salary || ! $request->monetization_days || ! $request->monetization_verified_at) {
            $this->fail('monetization', 'HR must verify the monetization details and salary before final approval.');
        }
        $this->validateCredits($employee, $request->leaveType, $request->toArray(), $year, $request->id);
        $credit = $employee->leaveCredits()->where('year', $year)->where('leave_type_id', $request->leave_type_id)->lockForUpdate()->firstOrFail();
        $before = (float) $credit->balance;
        $days = (float) $request->monetization_days;
        $credit->used = round((float) $credit->used + $days, 3);
        $credit->balance = round($before - $days, 3);
        $credit->save();
        $request->monetization_credit_before = $before;
        $request->monetization_credit_after = $credit->balance;
        $basis = $request->monetization_basis;
        $factor = (string) ($this->rulesForBasis($basis)['factor'] ?? self::FACTOR);
        $request->monetization_factor = $factor;
        $request->monetization_amount = $this->amount((float) $request->monetization_salary, $days, $basis);
        $request->monetization_posted_at = now();
        LeaveCreditTransaction::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $request->leave_type_id,
            'leave_request_id' => $request->id,
            'type' => 'monetization',
            'credit_year' => $year,
            'amount' => -$days,
            'balance_after' => $credit->balance,
            'effective_date' => now()->toDateString(),
            'description' => 'Approved leave-credit monetization',
            'metadata' => [
                'salary' => $request->monetization_salary,
                'factor' => $factor,
                'gross_amount' => $request->monetization_amount,
            ],
        ]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
