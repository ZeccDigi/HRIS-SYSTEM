<?php
use App\Models\CtoRequest;
use App\Models\Employee;
use App\Models\User;

test('CTO history search finds records beyond the first page and remains employee scoped', function () {
    $hr = User::factory()->create(['must_change_password'=>false, 'is_approved'=>true, 'account_status'=>'active']);
    Employee::create(['firstname'=>'HR','lastname'=>'Search','account_role'=>'hrstaff','user_id'=>$hr->id]);
    $owner = Employee::factory()->create(['account_role'=>'employee']);
    $other = Employee::factory()->create(['account_role'=>'employee']);
    foreach (range(1, 12) as $i) {
        CtoRequest::create(['employee_id'=>$owner->id,'type'=>'earn','hours'=>4,'date_start'=>$i===1?now()->startOfYear()->addDay()->toDateString():now()->startOfMonth()->toDateString(),'date_end'=>now()->startOfMonth()->toDateString(),'purpose'=>'Overtime','status'=>'approved','cto_balance_after'=>4*$i,'reference'=>$i===1?'FIND-OLDER-RECORD':'OTHER-'.$i,'credits_posted_at'=>now()->addMinutes($i),'credit_source'=>'hr_direct','recorded_by'=>$hr->id]);
    }
    CtoRequest::create(['employee_id'=>$other->id,'type'=>'earn','hours'=>4,'date_start'=>now()->startOfYear()->addDay()->toDateString(),'date_end'=>now()->toDateString(),'purpose'=>'Overtime','status'=>'approved','cto_balance_after'=>4,'reference'=>'FIND-OLDER-RECORD','credits_posted_at'=>now()]);
    $url = route('employees.coc-credit-history', $owner);
    $this->actingAs($hr)->getJson($url.'?year='.now()->year)->assertOk()->assertJsonPath('total',12)->assertJsonCount(10,'rows');
    $this->getJson($url.'?year='.now()->year.'&search=Jan%2002')->assertOk()->assertJsonPath('total',1)->assertJsonCount(1,'rows');
    $this->getJson($url.'?year='.now()->year.'&search=notfound')->assertOk()->assertJsonPath('total',0);
});
