<?php

use App\Models\CoreTimeRequest;
use App\Models\Employee;
use App\Models\User;

function coreTimeActor(string $role = 'employee'): User
{
    $user = User::factory()->create(['must_change_password' => false, 'is_approved' => true, 'account_status' => 'active', 'privacy_consent' => true]);
    Employee::create(['firstname' => 'Core', 'lastname' => 'Tester', 'account_role' => $role, 'user_id' => $user->id]);
    return $user->fresh();
}

function coreTimePayload(): array
{
    return ['core_time_start_date' => now('Asia/Manila')->toDateString(), 'core_time_end_date' => now('Asia/Manila')->addMonth()->toDateString(), 'core_time_schedule' => ['monday' => ['am_start' => '08:00', 'am_end' => '12:00', 'pm_start' => '13:00', 'pm_end' => '17:00']]];
}

test('employee submits and edits a pending schedule without changing attendance until HR approval', function () {
    $employee = coreTimeActor(); $hr = coreTimeActor('hrstaff');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors()->assertRedirect();
    $record = CoreTimeRequest::firstOrFail();
    expect($employee->employee->fresh()->core_time_schedule)->toBeNull();
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload())->assertSessionHasErrors('request');
    $payload = coreTimePayload(); $payload['reason'] = 'Updated request';
    $this->put(route('core-time.update', $record), $payload)->assertSessionHasNoErrors();
    $this->get(route('core-time.index'))->assertOk()->assertSee('Core Time');
    $this->actingAs($hr)->get(route('hr.core-time.index'))->assertOk()->assertSee('System Configuration')->assertSee('Manage Core Time');
    $this->get(route('hr.core-time.show', $record))->assertOk()->assertSee('Approve');
    $this->patch(route('hr.core-time.review', $record), ['status' => 'approved'])->assertSessionHasNoErrors();
    expect($record->fresh()->status)->toBe('approved')->and($record->fresh()->schedule_id)->not->toBeNull()
        ->and($employee->employee->fresh()->core_time_schedule['monday']['am_start'])->toBe('08:00');
    $count = $employee->employee->coreTimeSchedules()->count();
    $this->patch(route('hr.core-time.review', $record), ['status' => 'rejected', 'remarks' => 'Again'])->assertSessionHasErrors('request');
    expect($record->fresh()->status)->toBe('approved')->and($employee->employee->coreTimeSchedules()->count())->toBe($count);
    $this->actingAs($employee)->put(route('core-time.update', $record), $payload)->assertSessionHasErrors('request');
});

test('rejection requires remarks and does not assign a schedule', function () {
    $employee = coreTimeActor(); $hr = coreTimeActor('hrstaff');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload());
    $record = CoreTimeRequest::firstOrFail();
    $this->actingAs($hr)->patch(route('hr.core-time.review', $record), ['status' => 'rejected'])->assertSessionHasErrors('remarks');
    expect($record->fresh()->status)->toBe('pending');
    $this->patch(route('hr.core-time.review', $record), ['status' => 'rejected', 'remarks' => 'Please revise the period.'])->assertSessionHasNoErrors();
    expect($record->fresh()->remarks)->toBe('Please revise the period.')->and($employee->employee->fresh()->core_time_schedule)->toBeNull();
    $this->actingAs($employee)->get(route('core-time.show', $record))->assertOk()->assertSee('Please revise the period.');
});

test('requests are private and only HR or admin can review', function () {
    $employee = coreTimeActor(); $other = coreTimeActor(); $chief = coreTimeActor('chief');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload());
    $record = CoreTimeRequest::firstOrFail();
    $this->actingAs($other)->get(route('core-time.show', $record))->assertForbidden();
    $this->put(route('core-time.update', $record), coreTimePayload())->assertForbidden();
    $this->patch(route('hr.core-time.review', $record), ['status' => 'approved'])->assertForbidden();
    $this->actingAs($chief)->get(route('hr.core-time.index'))->assertForbidden();
});

test('invalid schedules and expired approvals are blocked', function () {
    $employee = coreTimeActor(); $hr = coreTimeActor('hrstaff');
    $payload = coreTimePayload(); $payload['core_time_schedule']['monday']['pm_start'] = '11:00';
    $this->actingAs($employee)->post(route('core-time.store'), $payload)->assertSessionHasErrors('core_time_schedule');
    $payload = coreTimePayload(); unset($payload['core_time_schedule']['monday']['am_end']);
    $this->post(route('core-time.store'), $payload)->assertSessionHasErrors();
    $this->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors();
    $record = CoreTimeRequest::firstOrFail();
    $record->update(['core_time_end_date' => now('Asia/Manila')->subDay()->toDateString()]);
    $this->actingAs($hr)->patch(route('hr.core-time.review', $record), ['status' => 'approved'])->assertSessionHasErrors('request');
    expect($record->fresh()->status)->toBe('pending');
});


test('a new approval labels the previous request inactive and shows remarks below the preview', function () {
    $employee = coreTimeActor(); $hr = coreTimeActor('hrstaff');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors();
    $first = CoreTimeRequest::latest('id')->firstOrFail();
    $this->actingAs($hr)->patch(route('hr.core-time.review', $first), ['status'=>'approved', 'remarks'=>'First approval'])->assertSessionHasNoErrors();
    expect($first->fresh()->schedule_state)->toBe('Active');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors();
    $second = CoreTimeRequest::latest('id')->firstOrFail();
    expect($first->fresh()->schedule_state)->toBe('Active');
    $this->actingAs($hr)->patch(route('hr.core-time.review', $second), ['status'=>'approved', 'remarks'=>'Latest approval'])->assertSessionHasNoErrors();
    expect($first->fresh()->schedule_state)->toBe('Inactive')->and($first->fresh()->status)->toBe('approved')
        ->and($second->fresh()->schedule_state)->toBe('Active');
    $this->actingAs($employee)->get(route('core-time.index'))->assertOk()->assertSee('Inactive')->assertSee('Active')->assertDontSee('First approval');
    $this->get(route('core-time.show', $first))->assertOk()->assertSeeInOrder(['Employee note', 'Approver Remarks', 'First approval']);
    $this->get(route('core-time.index', ['tab' => 'designation']))->assertOk()->assertViewHas('designation', fn ($record) => $record->id === $second->id)->assertSee('Latest Approved Core Time');
});

test('managed core time has two tabs year filtering and employee details review links', function () {
    $employee = coreTimeActor(); $hr = coreTimeActor('hrstaff');
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload());
    $record = CoreTimeRequest::firstOrFail();
    $url = route('employees.show', ['employee'=>$employee->employee->id, 'tab'=>'core-time', 'core_time_request'=>$record->id]);
    $this->actingAs($hr)->get(route('hr.core-time.index'))->assertOk()->assertSee('To Review Core Time')->assertSee('All Core Time')->assertSee($url);
    $this->get(route('hr.core-time.index', ['year'=>now('Asia/Manila')->year - 1]))->assertOk()->assertDontSee($url);
    $this->get($url)->assertOk()->assertSee('Approve')->assertSee('Core-Time Request');
    $this->patch(route('hr.core-time.review', $record), ['status'=>'approved', 'from_employee'=>1])->assertSessionHasNoErrors()->assertRedirect($url);
    $this->actingAs($employee)->get(route('core-time.index'))->assertOk()->assertSeeInOrder(['My Account', 'SALN', 'Core Time']);
});



test('employee core time uses a request modal and filters only their own request table', function () {
    $employee = coreTimeActor(); $other = coreTimeActor();
    $this->actingAs($other)->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors();
    $otherRequest = CoreTimeRequest::latest('id')->firstOrFail();
    $this->actingAs($employee)->post(route('core-time.store'), coreTimePayload())->assertSessionHasNoErrors();
    $ownRequest = CoreTimeRequest::latest('id')->firstOrFail();
    $response = $this->get(route('core-time.index'))->assertOk()->assertSee('Request Core Time')->assertSee('Edit pending request')->assertSee('Designation');
    expect($response->viewData('requests')->pluck('id')->all())->toBe([$ownRequest->id]);
    $dom = new DOMDocument; @$dom->loadHTML($response->getContent());
    $form = $dom->getElementById('core-time-request-form');
    expect($form)->not->toBeNull()->and($form->getAttribute('action'))->toBe(route('core-time.store'));
    $editResponse = $this->get(route('core-time.index', ['edit' => $ownRequest->id]))->assertOk()->assertSee('Edit Pending Core-Time Request');
    $editDom = new DOMDocument; @$editDom->loadHTML($editResponse->getContent());
    $editForm = $editDom->getElementById('core-time-request-form');
    expect($editForm)->not->toBeNull()->and($editForm->getAttribute('action'))->toBe(route('core-time.update', $ownRequest));
    $node = $form->parentNode;
    while ($node instanceof DOMElement && !$node->hasAttribute('x-on:open-modal.window')) $node = $node->parentNode;
    expect($node instanceof DOMElement)->toBeTrue()->and($node->getAttribute('x-on:open-modal.window'))->toContain('core-time-request');
    $this->get(route('core-time.index', ['search' => 'rejected']))->assertOk()->assertViewHas('requests', fn ($rows) => $rows->isEmpty());
    $this->get(route('core-time.index', ['year' => now('Asia/Manila')->year - 1]))->assertOk()->assertViewHas('requests', fn ($rows) => $rows->isEmpty());
    $this->get(route('core-time.show', $otherRequest))->assertForbidden();
    $invalid = coreTimePayload(); $invalid['core_time_end_date'] = 'invalid';
    $this->from(route('core-time.index'))->put(route('core-time.update', $ownRequest), $invalid)->assertSessionHasErrors('core_time_end_date');
    $this->get(route('core-time.index'))->assertOk()->assertSee('show: true', false);
});
