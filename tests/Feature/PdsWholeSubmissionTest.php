<?php
use App\Models\Employee;
use App\Models\User;
use App\Services\PdsSubmissionService;
use App\Services\PdsSnapshotService;
use Illuminate\Support\Facades\Notification;

function pdsSubmissionActor(): array
{
    Notification::fake();
    $user=User::factory()->create(['must_change_password'=>false,'is_approved'=>true,'account_status'=>'active']);
    $employee=Employee::factory()->for($user)->create(['account_role'=>'employee','profile_picture'=>'existing-photo.png','e_signature_path'=>'existing-signature.png']);
    return [$user, $employee];
}

test('PDS submission rejects partial sections without saving or notifying', function () {
    [$user,$employee]=pdsSubmissionActor();
    $this->actingAs($user)->put(route('pds.update'), ['personal'=>['surname'=>'Changed']])->assertSessionHasErrors(['personal.firstname','education','references']);
    expect($employee->pdsPersonal()->count())->toBe(0)->and($employee->pdsSectionReviews()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('one complete PDS submission accepts explicit NA and requires actual answers and documents', function () {
    [$user,$employee]=pdsSubmissionActor();
    $payload=completePdsPayload();
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasNoErrors()->assertRedirect();
    expect($employee->fresh()->pds_na_fields)->toContain('children','personal.umid_no')->and($employee->pdsSectionReviews()->where('status','pending')->count())->toBe(9);
    $this->get(route('pds.edit'))->assertOk()->assertSee('Submit PDS Update')->assertSee('pds-editor-config',false);
    unset($payload['questionnaire']['q36']);
    $this->put(route('pds.update'),$payload)->assertSessionHasErrors('questionnaire.q36');
    $payload=completePdsPayload();$payload['questionnaire']['q40_b']='1';
    $this->put(route('pds.update'),$payload)->assertSessionHasErrors('questionnaire.q40_b_details');
});

test('changed fields reflect approved values and disappear after a full reversion', function () {
    [$user,$employee]=pdsSubmissionActor();$payload=completePdsPayload();
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    $sections=$employee->pdsSectionReviews()->pluck('section_name')->all();
    app(PdsSnapshotService::class)->publishSections($employee->fresh(),$sections);
    $employee->pdsSectionReviews()->update(['status'=>'approved','changed_fields'=>'[]']);
    $payload['personal']['place_of_birth']='Tagum City';
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    expect($employee->pdsSectionReviews()->where('section_name','Personal Information')->first()->changed_fields)->toBe(['place_of_birth']);
    $payload['personal']['place_of_birth']='Davao City';
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    $review=$employee->pdsSectionReviews()->where('section_name','Personal Information')->first();
    expect($review->status)->toBe('approved')->and($review->changed_fields)->toBe([]);
});

test('NA cannot bypass mandatory identity or reference requirements', function () {
    [$user,$employee]=pdsSubmissionActor();$payload=completePdsPayload();$payload['pds_na'][]='personal.firstname';
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasErrors('pds_na');
    $payload=completePdsPayload();$payload['references'][0]['name']='N/A';
    $this->put(route('pds.update'),$payload)->assertSessionHasErrors('references.0.name');
});

test('salary formatting and boolean representations do not create false PDS changes', function () {
    [$user,$employee]=pdsSubmissionActor(); $payload=completePdsPayload();
    $payload['pds_na']=array_values(array_diff($payload['pds_na'],['work_experience']));
    foreach (['date_to','salary_grade','salary_step','salary_schedule_year'] as $key) $payload['pds_na'][]='work_experience.0.'.$key;
    $payload['work_experience']=[['date_from'=>'2024-01-01','date_to'=>'','position_title'=>'Officer','company'=>'Agency','monthly_salary'=>'1234.50','salary_grade'=>'','salary_step'=>'','salary_schedule_year'=>'','appointment_status'=>'Permanent','is_gov_service'=>'0']];
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    app(PdsSnapshotService::class)->publishSections($employee->fresh(),$employee->pdsSectionReviews()->pluck('section_name')->all());
    $employee->pdsSectionReviews()->update(['status'=>'approved','changed_fields'=>'[]']);
    $payload['work_experience'][0]['monthly_salary']='1,234.50';
    $payload['work_experience'][0]['is_gov_service']=false;
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    expect($employee->pdsSectionReviews()->where('section_name','Work Experience')->first()->status)->toBe('approved');
});

test('an invalid date or missing declaration document cannot be submitted', function () {
    [$user,$employee]=pdsSubmissionActor(); $payload=completePdsPayload(); $payload['personal']['date_of_birth']='not a date';
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasErrors('personal.date_of_birth');
    $employee->update(['profile_picture'=>null,'e_signature_path'=>null]);
    $this->put(route('pds.update'),completePdsPayload())->assertSessionHasErrors(['pds_photo','pds_signature']);
    expect($employee->pdsPersonal()->count())->toBe(0);
});

test('HR reviews the submitted PDS as a whole and sees changed tab indicators', function () {
    [$user,$employee]=pdsSubmissionActor();
    $this->actingAs($user)->put(route('pds.update'),completePdsPayload())->assertSessionHasNoErrors();
    $hr=User::factory()->create(['must_change_password'=>false,'is_approved'=>true,'account_status'=>'active']);
    Employee::factory()->for($hr)->create(['account_role'=>'hrstaff']);
    $this->actingAs($hr)->get(route('employees.pds.show', ['employee'=>$employee,'year'=>now()->year]))->assertOk()->assertSee('Verify PDS')->assertSee('Reject PDS')->assertSee('data-pds-change-dot',false)->assertDontSee('name="section_name"',false);
    $this->post(route('pds-reviews.reject-all',$employee),[])->assertSessionHasErrors('remarks');
    $this->post(route('pds-reviews.approve-all',$employee),['year'=>now()->year])->assertSessionHasNoErrors();
    expect($employee->pdsSectionReviews()->where('status','approved')->count())->toBe(9);
});

test('pending photo and signature changes remain flagged on later whole PDS submissions', function () {
    \Illuminate\Support\Facades\Storage::fake('public_uploads');
    \Illuminate\Support\Facades\Storage::fake('signatures');
    [$user,$employee]=pdsSubmissionActor();$payload=completePdsPayload();
    $this->actingAs($user)->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    app(PdsSnapshotService::class)->publishSections($employee->fresh(),$employee->pdsSectionReviews()->pluck('section_name')->all());
    $employee->pdsSectionReviews()->update(['status'=>'approved','changed_fields'=>'[]']);
    $payload['pds_photo']=\Illuminate\Http\UploadedFile::fake()->image('new-photo.png');
    $payload['pds_signature']=\Illuminate\Http\UploadedFile::fake()->image('new-signature.png');
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    unset($payload['pds_photo'],$payload['pds_signature']);
    $payload['personal']['place_of_birth']='Tagum City';
    $this->put(route('pds.update'),$payload)->assertSessionHasNoErrors();
    expect($employee->pdsSectionReviews()->where('section_name','Personal Information')->first()->changed_fields)->toContain('pds_photo')
        ->and($employee->pdsSectionReviews()->where('section_name','References')->first()->changed_fields)->toContain('gov_id.signature_path');
});
