<?php

use App\Models\Employee;
use App\Models\CtoRequest;
use App\Models\User;

test('HR can add CTO hours with an audit entry', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $this->travelTo(\Carbon\Carbon::parse('2026-11-20', 'Asia/Manila'));
    $hr = User::factory()->create(['must_change_password' => false]);
    Employee::factory()->for($hr)->create(['account_role' => 'hrstaff']);
    $employee = Employee::factory()->create(['account_role' => 'employee', 'cto_balance' => 2.25]);
    $url = route('employees.cto-credits.store', $employee);

    $this->actingAs($employee->user)->post($url, ['hours' => '1.50', 'reason' => 'Opening balance'])->assertForbidden();
    $this->actingAs($hr)->post($url, ['hours' => '-1', 'reason' => 'Invalid'])
        ->assertSessionHasErrorsIn('ctoCredit', 'hours');

    $this->post($url, ['hours' => '2.00', 'overtime_date' => '2026-11-19'])
        ->assertRedirect(route('employees.show', ['employee' => $employee, 'tab' => 'cto-credits']));
    expect((float) $employee->fresh()->cto_balance)->toBe(4.25);
    $this->assertDatabaseHas('activity_audits', ['user_id' => $hr->id, 'action' => 'Add CTO Credits']);
});

test('HR can return a CTO request for correction and the employee can edit it again', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $hr = User::factory()->create(['must_change_password' => false]);
    Employee::factory()->for($hr)->create(['account_role' => 'hrstaff']);
    $employeeUser = User::factory()->create(['must_change_password' => false]);
    $employee = Employee::factory()->for($employeeUser)->create(['account_role' => 'employee']);
    $cto = CtoRequest::create([
        'employee_id' => $employee->id,
        'type' => 'use',
        'date_start' => now()->toDateString(),
        'date_end' => now()->toDateString(),
        'hours' => 1,
        'purpose' => 'Return workflow check',
        'status' => 'pending',
        'hrstaff_status' => 'pending',
        'chief_status' => 'pending',
        'rd_status' => 'pending',
    ]);

    $url = route('cto.update-status', $cto);
    $this->actingAs($hr)->putJson($url, ['status' => 'returned'])->assertUnprocessable()->assertJsonValidationErrors('remarks');
    $this->put($url, ['status' => 'returned', 'remarks' => 'Please correct the covered dates.'])->assertRedirect();

    expect($cto->fresh()->status)->toBe('returned')
        ->and($cto->fresh()->hrstaff_status)->toBe('returned')
        ->and($cto->fresh()->canBeEditedBy($employee))->toBeTrue();
});
