<?php

use App\Models\Employee;
use App\Models\RetirementRecord;
use App\Models\User;
use App\Services\RetirementLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records bulk retirements with a 7-day grace period and archives after 7 days while keeping retirement records', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00', 'Asia/Manila'));

    $hrUser = User::factory()->create([
        'role' => 'hrstaff',
        'account_status' => 'active',
        'must_change_password' => false,
    ]);

    $u1 = User::factory()->create(['role' => 'employee', 'account_status' => 'active', 'must_change_password' => false]);
    $u2 = User::factory()->create(['role' => 'employee', 'account_status' => 'active', 'must_change_password' => false]);

    $e1 = Employee::create([
        'lastname' => 'Santos',
        'firstname' => 'Elena',
        'division' => 'Admin',
        'position' => 'Officer',
        'account_role' => 'employee',
        'employment_status' => 'Regular',
        'user_id' => $u1->id,
    ]);

    $e2 = Employee::create([
        'lastname' => 'Reyes',
        'firstname' => 'Marco',
        'division' => 'Finance',
        'position' => 'Analyst',
        'account_role' => 'employee',
        'employment_status' => 'Regular',
        'user_id' => $u2->id,
    ]);

    $response = $this->actingAs($hrUser)->post(route('employees.retirements.store'), [
        'employee_ids' => [$e1->id, $e2->id],
        'retirement_type' => 'Compulsory (65)',
        'retirement_date' => '2026-12-04',
        'remarks' => 'Batch December',
    ]);

    $response->assertRedirect(route('employees.index', ['tab' => 'retirement']));

    expect(RetirementRecord::count())->toBe(2);

    $r1 = RetirementRecord::where('employee_id', $e1->id)->firstOrFail();
    expect($r1->account_archive_at->toDateString())->toBe('2026-12-11')
        ->and($r1->archived_at)->toBeNull();

    // During the 7-day grace period, employees remain active and unarchived
    Carbon::setTestNow(Carbon::parse('2026-12-10 23:59:00', 'Asia/Manila'));
    expect(app(RetirementLifecycleService::class)->processDueArchives())->toBe(0);
    expect($e1->fresh()->trashed())->toBeFalse()
        ->and($u1->fresh()->account_status)->toBe('active');

    // After 7 days elapse, employees are archived and accounts disabled, while retirement records remain
    Carbon::setTestNow(Carbon::parse('2026-12-11 00:05:00', 'Asia/Manila'));
    expect(app(RetirementLifecycleService::class)->processDueArchives())->toBe(2);

    expect(Employee::withTrashed()->find($e1->id)?->trashed())->toBeTrue()
        ->and(Employee::withTrashed()->find($e2->id)?->trashed())->toBeTrue()
        ->and($u1->fresh()->account_status)->toBe('disabled')
        ->and($u2->fresh()->account_status)->toBe('disabled')
        ->and(RetirementRecord::count())->toBe(2)
        ->and($r1->fresh()->archived_at)->not->toBeNull()
        ->and($r1->fresh()->employee?->lastname)->toBe('Santos');

    Carbon::setTestNow();
});
