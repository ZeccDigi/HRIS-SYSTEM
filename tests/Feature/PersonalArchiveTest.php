<?php

use App\Models\CtoRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LocatorSlip;
use App\Models\TravelOrder;
use App\Models\User;

function personalArchiveActor(string $role, string $division = 'Archive Division'): User
{
    $user = User::factory()->create(['must_change_password' => false, 'is_approved' => true, 'account_status' => 'active', 'privacy_consent' => true]);
    Employee::factory()->for($user)->create(['firstname' => 'Archive', 'lastname' => ucfirst($role), 'account_role' => $role, 'division' => $division]);

    return $user->fresh();
}

function personalArchiveRecords(Employee $employee): array
{
    $date = now('Asia/Manila')->toDateString();
    $type = LeaveType::firstOrCreate(['name' => 'Archive Leave'], ['is_active' => true]);

    return [
        'leave' => LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => $date, 'end_date' => $date, 'date_filed' => $date, 'reason' => 'Archive sample', 'status' => 'pending', 'hrstaff_status' => 'approved', 'chief_status' => 'pending', 'rd_status' => 'pending']),
        'cto' => CtoRequest::create(['employee_id' => $employee->id, 'type' => 'use', 'date_start' => $date, 'date_end' => $date, 'hours' => 4, 'purpose' => 'Archive sample', 'status' => 'pending', 'hrstaff_status' => 'approved', 'chief_status' => 'pending', 'rd_status' => 'pending']),
        'travel-orders' => TravelOrder::create(['employee_id' => $employee->id, 'ta_number' => 'TA-ARCHIVE-'.$employee->id, 'travel_type' => 'local', 'travel_date_start' => $date, 'travel_date_end' => $date, 'places_of_travel' => 'Digos', 'purpose' => 'Archive sample', 'status' => 'pending', 'recordofficer_status' => 'pending', 'rd_status' => 'pending', 'tar_status' => 'submitted', 'tar_review_status' => 'pending_chief', 'tar_submitted_at' => now()]),
        'locator-slips' => LocatorSlip::create(['employee_id' => $employee->id, 'date_covered' => $date, 'type' => 'Official Business', 'destination' => 'Digos', 'purpose' => 'Archive sample', 'status' => 'pending']),
    ];
}

function personalArchiveList(string $category): array
{
    return match ($category) {
        'leave' => [route('leave-applications.all'), 'leaves'],
        'cto' => [route('hr.cto.index', ['tab' => 'all']), 'allCtoRequests'],
        'travel-orders' => [route('hr.travel-orders.index', ['tab' => 'all']), 'allTravelOrders'],
        'locator-slips' => [route('hr.locator-slips.index', ['tab' => 'all']), 'allLocatorSlips'],
    };
}

test('configuration is restricted to HR and Admin while approvers get their own Archive link', function () {
    foreach (['chief', 'regionaldirector', 'recordofficer', 'employee'] as $role) {
        $this->actingAs(personalArchiveActor($role));
        $this->get(route('utilities.index'))->assertForbidden();
        $this->get(route('audit-logs.login'))->assertForbidden();
        $this->get(route('archive.index'))->assertForbidden();
        $this->post(route('utilities.options.store'), ['group_key' => 'civil_statuses', 'label' => 'Forbidden'])->assertForbidden();
        $this->get(route('holidays.index'))->assertForbidden();
        $this->get(route('leave-types.index'))->assertForbidden();
        $page = $this->get(route('dashboard'))->assertOk()->assertDontSee('System Configuration')->assertDontSee(route('utilities.index'));
        if ($role !== 'employee') {
            $page->assertSee(route('personal-archive.index'));
        } else {
            $this->get(route('personal-archive.index'))->assertForbidden();
        }
    }
    foreach (['admin', 'hrstaff'] as $role) {
        $this->actingAs(personalArchiveActor($role))->get(route('dashboard'))->assertOk()->assertSee('System Configuration')->assertSee(route('utilities.index'));
        $this->get(route('archive.index'))->assertOk();
    }
});

test('chief personal archives hide each managed record only from that account and restore it', function () {
    $chief = personalArchiveActor('chief');
    $other = personalArchiveActor('chief');
    $hr = personalArchiveActor('hrstaff');
    $owner = personalArchiveActor('employee');
    foreach (personalArchiveRecords($owner->employee) as $category => $record) {
        $before = $record->fresh()->getAttributes();
        [$url, $key] = personalArchiveList($category);
        $this->actingAs($chief)->get($url)->assertOk()->assertViewHas($key, fn ($rows) => $rows->contains('id', $record->id))->assertSee(route('personal-archive.store', ['category' => $category, 'record' => $record->id]));
        $this->post(route('personal-archive.store', ['category' => $category, 'record' => $record->id]))->assertRedirect();
        $this->get($url)->assertOk()->assertViewHas($key, fn ($rows) => ! $rows->contains('id', $record->id));
        $this->get(route('personal-archive.index', ['tab' => $category]))->assertOk()->assertViewHas('records', fn ($rows) => $rows->contains('id', $record->id));
        $this->actingAs($other)->get($url)->assertOk()->assertViewHas($key, fn ($rows) => $rows->contains('id', $record->id));
        $this->actingAs($hr)->get($url)->assertOk()->assertViewHas($key, fn ($rows) => $rows->contains('id', $record->id));
        expect($record->fresh()->getAttributes())->toBe($before);
        $this->actingAs($chief)->delete(route('personal-archive.restore', ['category' => $category, 'record' => $record->id]))->assertRedirect();
        $this->get($url)->assertOk()->assertViewHas($key, fn ($rows) => $rows->contains('id', $record->id));
    }
    $this->assertDatabaseCount('personal_archives', 0);
});

test('Director and Records Officer can independently archive and restore the same TA', function () {
    $owner = personalArchiveActor('employee');
    $record = personalArchiveRecords($owner->employee)['travel-orders'];
    $director = personalArchiveActor('regionaldirector');
    $records = personalArchiveActor('recordofficer');
    $target = ['category' => 'travel-orders', 'record' => $record->id];
    foreach ([$director, $records] as $user) {
        $this->actingAs($user)->post(route('personal-archive.store', $target))->assertRedirect();
        $this->post(route('personal-archive.store', $target))->assertRedirect();
        $this->get(route('hr.travel-orders.index', ['tab' => 'all']))->assertOk()->assertViewHas('allTravelOrders', fn ($rows) => $rows->isEmpty());
    }
    $this->assertDatabaseCount('personal_archives', 2);
    $this->actingAs($director)->delete(route('personal-archive.restore', $target))->assertRedirect();
    $this->get(route('hr.travel-orders.index', ['tab' => 'all']))->assertOk()->assertViewHas('allTravelOrders', fn ($rows) => $rows->contains('id', $record->id));
    $this->actingAs($records)->get(route('hr.travel-orders.index', ['tab' => 'all']))->assertOk()->assertViewHas('allTravelOrders', fn ($rows) => $rows->isEmpty());
    expect($record->fresh()->deleted_at)->toBeNull()->and($record->fresh()->status)->toBe('pending');
});

test('archives enforce role division and account ownership without granting global deletion', function () {
    $chief = personalArchiveActor('chief');
    $other = personalArchiveActor('chief');
    $records = personalArchiveActor('recordofficer');
    $owner = personalArchiveActor('employee');
    $outside = personalArchiveActor('employee', 'Other Division');
    $own = personalArchiveRecords($owner->employee);
    $foreign = personalArchiveRecords($outside->employee);
    $this->actingAs($chief)->post(route('personal-archive.store', ['category' => 'leave', 'record' => $foreign['leave']->id]))->assertNotFound();
    $this->post(route('personal-archive.store', ['category' => 'leave', 'record' => $own['leave']->id]))->assertRedirect();
    $this->actingAs($other)->get(route('personal-archive.index', ['tab' => 'leave']))->assertOk()->assertViewHas('records', fn ($rows) => $rows->isEmpty());
    $this->delete(route('personal-archive.restore', ['category' => 'leave', 'record' => $own['leave']->id]))->assertNotFound();
    $this->assertDatabaseCount('personal_archives', 1);
    foreach (['leave', 'cto', 'locator-slips', 'logs', 'utility-salary-rates'] as $category) {
        $this->actingAs($records)->post(route('personal-archive.store', ['category' => $category, 'record' => 1]))->assertForbidden();
    }
    $this->actingAs($chief)->delete(route('leave-applications.destroy', $own['leave']))->assertForbidden();
    $this->delete(route('hr.travel-orders.destroy', $own['travel-orders']))->assertForbidden();
    $this->patch(route('archive.restore', ['category' => 'leave', 'record' => $own['leave']->id]))->assertForbidden();
    expect($own['leave']->fresh()->deleted_at)->toBeNull();
});

test('personal archives do not change the employee view or shared HR archive and restoration', function () {
    $chief = personalArchiveActor('chief');
    $hr = personalArchiveActor('hrstaff');
    $owner = personalArchiveActor('employee');
    $record = personalArchiveRecords($owner->employee)['leave'];
    $target = ['category' => 'leave', 'record' => $record->id];
    $this->actingAs($chief)->post(route('personal-archive.store', $target));
    $this->actingAs($owner)->get(route('leaves.index'))->assertOk()->assertViewHas('leaves', fn ($rows) => $rows->contains('id', $record->id));
    $this->actingAs($hr)->delete(route('leave-applications.destroy', $record))->assertRedirect();
    $this->assertSoftDeleted('leave_requests', ['id' => $record->id]);
    $this->actingAs($chief)->delete(route('personal-archive.restore', $target))->assertNotFound();
    $this->actingAs($hr)->patch(route('archive.restore', $target))->assertRedirect();
    $this->actingAs($chief)->get(route('personal-archive.index', ['tab' => 'leave']))->assertOk()->assertViewHas('records', fn ($rows) => $rows->contains('id', $record->id));
});

test('personal archives remove records from own pending lists and dashboard without changing another chief counts', function () {
    $chief = personalArchiveActor('chief');
    $other = personalArchiveActor('chief');
    $owner = personalArchiveActor('employee');
    $records = personalArchiveRecords($owner->employee);
    $leave = $records['leave'];
    $this->actingAs($chief)->get(route('leave-applications.index'))->assertOk()->assertViewHas('leaves', fn ($rows) => $rows->contains('id', $leave->id));
    $this->post(route('personal-archive.store', ['category' => 'leave', 'record' => $leave->id]));
    $this->get(route('leave-applications.index'))->assertOk()->assertViewHas('leaves', fn ($rows) => $rows->isEmpty());
    $this->get(route('dashboard'))->assertOk()->assertViewHas('approvalCounts', fn ($counts) => $counts->firstWhere('label', 'Leave')['count'] === 0);
    $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertViewHas('approvalCounts', fn ($counts) => $counts->firstWhere('label', 'Leave')['count'] === 1);
    expect($leave->fresh()->status)->toBe('pending');
});
