<?php
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\User;

test('leave picker includes every active type without depending on profile eligibility or default credits', function () {
    $user=User::factory()->create(['must_change_password'=>false]);
    $employee=Employee::factory()->for($user)->create(['account_role'=>'employee','employment_status'=>'Regular']);
    $employee->pdsPersonal()->create(['sex'=>'Male','civil_status'=>'Single']);
    foreach(['Vacation Leave','Solo Parent Leave','Maternity Leave','Paternity Leave','VAWC Leave','Study Leave','Custom Leave'] as $name) LeaveType::create(['name'=>$name,'is_active'=>true,'days_per_year'=>7]);
    LeaveType::create(['name'=>'Inactive Leave','is_active'=>false]);
    $response=$this->actingAs($user)->get(route('leaves.create',['modal'=>1]))->assertOk();
    expect($response->viewData('leaveTypes')->pluck('name')->all())->toContain('Solo Parent Leave','Maternity Leave','Paternity Leave','VAWC Leave','Custom Leave')->not->toContain('Inactive Leave');
    $html=$response->getContent();$dom=new DOMDocument;@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
    expect($xpath->query('//*[@data-selected-leave-credits and @x-show="info"]')->length)->toBe(1);
    expect($xpath->query('//button[contains(@class,"w-full text-left")]/descendant::span[contains(@class,"rounded-full")]')->length)->toBe(0);
    $response->assertSee('Available Credits');
});
