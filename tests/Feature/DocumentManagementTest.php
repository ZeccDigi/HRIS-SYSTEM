<?php
use App\Models\Employee;
use App\Models\User;
use App\Models\PdsSnapshot;
use App\Services\PdsCompletionService;

function documentManager(string $role='hrstaff'): User {
    $user=User::factory()->create(['must_change_password'=>false,'is_approved'=>true,'account_status'=>'active','privacy_consent'=>true]);
    Employee::factory()->for($user)->create(['account_role'=>$role]);return $user->fresh();
}
test('PDS and SALN management list only their own submissions with direct document views', function () {
    $hr=documentManager();$employee=Employee::factory()->create(['firstname'=>'Submitted','lastname'=>'Employee','service_start_date'=>'2020-01-01','account_role'=>'employee']);
    $snapshot=PdsSnapshot::create(['employee_id'=>$employee->id,'year'=>now()->year,'data'=>[],'reviews'=>[],'submitted_at'=>now()]);
    $draftEmployee=Employee::factory()->create(['firstname'=>'Unsubmitted','lastname'=>'Draft']);
    PdsSnapshot::create(['employee_id'=>$draftEmployee->id,'year'=>now()->year,'data'=>[]]);
    $pending=$employee->salns()->create(['type_of_filing'=>'annual_filing','as_of_date'=>now()->year.'-12-31','declarant_info'=>[],'filing_status'=>'not_applicable','review_status'=>'pending','submitted_at'=>now()]);
    $approved=$employee->salns()->create(['type_of_filing'=>'annual_filing','as_of_date'=>now()->year.'-12-31','declarant_info'=>[],'filing_status'=>'not_applicable','review_status'=>'approved','submitted_at'=>now()]);
    $this->actingAs($hr)->get(route('hr.documents.index'))->assertOk()->assertSee('To Review PDS')->assertSee('>To Review</span>', false)->assertSee('All PDS')->assertDontSee('To Review SALN')->assertDontSee('All SALN')->assertDontSee('Unsubmitted Draft')->assertSee(route('employees.show',['employee'=>$employee,'tab'=>'pds','pds_year'=>now()->year,'documents_tab'=>'pending-pds']));
    $this->get(route('hr.saln.index'))->assertOk()->assertSee('To Review SALN')->assertSee('>To Review</span>', false)->assertSee('All SALN')->assertDontSee('To Review PDS')->assertViewHas('requests',fn($rows)=>$rows->total()===1&&$rows->first()['record']->id===$pending->id);
    $this->get(route('hr.saln.index',['tab'=>'all']))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===2);
    $this->get(route('hr.documents.index',['search'=>'Submitted Employee']))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===1);
    $this->get(route('hr.documents.index',['search'=>'unmatched']))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===0);
    foreach(PdsCompletionService::SECTIONS as $names)$employee->pdsSectionReviews()->create(['section_name'=>$names[0],'status'=>'approved']);
    $this->get(route('hr.documents.index'))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===0);
    $this->get(route('hr.documents.index',['tab'=>'all-pds']))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===1&&$rows->first()['status']==='approved');
    $this->get(route('hr.documents.index',['year'=>now()->year-1]))->assertOk()->assertViewHas('requests',fn($rows)=>$rows->total()===0);
});
test('employee and other work roles cannot use HR document management', function () {
    foreach(['employee','chief','regionaldirector','recordofficer'] as $role) {
        $this->actingAs(documentManager($role))->get(route('hr.documents.index'))->assertForbidden();
        $this->get(route('hr.saln.index'))->assertForbidden();
    }
    $this->actingAs(documentManager('admin'))->get(route('hr.documents.index'))->assertOk();
    $this->get(route('hr.saln.index'))->assertOk();
});
test('plain PDS form needs no NA checkboxes and citizenship remains stable on repeated saves', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $owner=documentManager('employee');$employee=$owner->employee;
    $employee->update(['profile_picture'=>'existing-photo.png','e_signature_path'=>'existing-signature.png']);
    $payload=completePdsPayload();unset($payload['pds_na']);
    $payload['personal']['citizenship_type']='';$payload['personal']['citizenship_country']='';
    $this->actingAs($owner)->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    app(\App\Services\PdsSnapshotService::class)->publishSections($employee->fresh(),$employee->pdsSectionReviews()->pluck('section_name')->all());
    $employee->pdsSectionReviews()->update(['status'=>'approved','changed_fields'=>'[]']);
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    expect($employee->pdsPersonal()->first()->citizenship)->toBe('Filipino')
        ->and($employee->pdsSectionReviews()->where('section_name','Personal Information')->first()->changed_fields)->toBe([]);
    $this->get(route('pds.edit'))->assertOk()->assertDontSee('Pending HR Approval')->assertDontSee('sections approved by HR.')->assertSee('Complete — HR Approved');
});


test('document manager uses icon actions leading to employee document tables before preview', function () {
    $hr = documentManager(); $owner = documentManager('employee'); $employee = $owner->employee;
    PdsSnapshot::create(['employee_id' => $employee->id, 'year' => now()->year, 'data' => [], 'reviews' => [], 'submitted_at' => now()]);
    $employee->salns()->create(['type_of_filing' => 'annual_filing', 'as_of_date' => now()->year.'-12-31', 'declarant_info' => [], 'filing_status' => 'not_applicable', 'review_status' => 'pending', 'submitted_at' => now()]);
    foreach (['pds', 'saln'] as $document) {
        $indexRoute = $document === 'pds' ? 'hr.documents.index' : 'hr.saln.index';
        $response = $this->actingAs($hr)->get(route($indexRoute))->assertOk();
        $url = route('employees.show', ['employee' => $employee, 'tab' => $document, $document.'_year' => now()->year, 'documents_tab' => 'pending-'.$document]);
        $dom = new DOMDocument; @$dom->loadHTML($response->getContent()); $xpath = new DOMXPath($dom);
        $actions = $xpath->query('//tbody/tr/td[last()]/a');
        expect($actions->length)->toBe(1)->and(trim($actions->item(0)->textContent))->toBe('')
            ->and($actions->item(0)->getAttribute('href'))->toBe($url)->and($actions->item(0)->getAttribute('aria-label'))->toContain('View');
        $this->get($url)->assertOk()->assertSee('Open Preview')->assertSee(route($indexRoute, ['tab' => 'pending', 'year' => now()->year]));
    }
});

test('PDS form and document preview use the same saved approver remarks card', function () {
    $hr = documentManager(); $owner = documentManager('employee'); $employee = $owner->employee;
    $employee->pdsPersonal()->create(['surname' => 'Tester', 'firstname' => 'Ana']);
    foreach (['Personal Information', 'Family Background'] as $section) $employee->pdsSectionReviews()->create(['section_name' => $section, 'status' => 'rejected', 'remarks' => 'Please correct the submitted details.', 'changed_fields' => ['surname']]);
    foreach ([route('employees.pds.show', $employee), route('employees.pds.print', $employee)] as $url) {
        $response = $this->actingAs($hr)->get($url)->assertOk()->assertSee('HR Remarks');
        $dom = new DOMDocument; @$dom->loadHTML($response->getContent()); $xpath = new DOMXPath($dom);
        expect($xpath->query('//section[@data-pds-hr-remarks]//p[normalize-space()="Please correct the submitted details."]')->length)->toBe(1);
    }
    $this->actingAs($owner)->get(route('pds.edit'))->assertOk()->assertSee('HR Remarks')->assertDontSee('HR Remarks (Rejected)');
});


test('To Review appears in document tables while opened PDS retains white HR review and changed fields', function () {
    $hr = documentManager(); $owner = documentManager('employee'); $employee = $owner->employee;
    $employee->pdsPersonal()->create(['surname' => 'Tester', 'firstname' => 'Ana']);
    $employee->pdsSectionReviews()->create(['section_name' => 'Personal Information', 'status' => 'pending', 'changed_fields' => ['surname', '_initial_submission']]);
    PdsSnapshot::create(['employee_id' => $employee->id, 'year' => now()->year, 'data' => [], 'reviews' => [], 'submitted_at' => now()]);
    $this->actingAs($hr)->get(route('hr.documents.index'))->assertOk()->assertSee('To Review PDS')->assertSee('>To Review</span>', false)->assertDontSee('>Pending</span>', false);
    $response = $this->get(route('employees.pds.show', $employee))->assertOk()->assertSee('HR Review')->assertSee('To Review')->assertSee('Changed fields')->assertSee('Approve All');
    $dom = new DOMDocument; @$dom->loadHTML($response->getContent()); $xpath = new DOMXPath($dom);
    $panel = $xpath->query('//section[@data-pds-hr-review]')->item(0);
    expect($panel)->not->toBeNull()->and($panel->getAttribute('class'))->toContain('bg-white')
        ->and($panel->textContent)->toContain('Surname')->not->toContain('Initial Submission');
    expect($xpath->query('//div[@data-pds-changed-fields]//li')->length)->toBe(1);
});
