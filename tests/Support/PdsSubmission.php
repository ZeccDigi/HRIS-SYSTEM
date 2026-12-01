<?php

use App\Services\PdsSubmissionService;

function completePdsPayload(): array
{
    $personal = array_fill_keys(PdsSubmissionService::FIELDS['personal'], 'N/A');
    $personal = array_merge($personal, ['surname'=>'Example','firstname'=>'Employee','date_of_birth'=>'1995-01-02','place_of_birth'=>'Davao City','sex'=>'Female','civil_status'=>'Single','citizenship'=>'Filipino','res_region'=>'Region XI','res_province'=>'Davao del Sur','res_city'=>'Davao City','res_barangay'=>'Barangay 1','res_zip_code'=>'8000','perm_region'=>'Region XI','perm_province'=>'Davao del Sur','perm_city'=>'Davao City','perm_barangay'=>'Barangay 1','perm_zip_code'=>'8000','mobile_no'=>'0917-123-4567','email_address'=>'employee@example.test']);
    return ['personal'=>$personal, 'family'=>array_fill_keys(PdsSubmissionService::FIELDS['family'],'N/A'),
        'pds_na'=>['children','eligibility','work_experience','voluntary','training','others'],
        'education'=>[['level'=>'College','school_name'=>'Example University','course'=>'Information Technology','period_from'=>'2012','period_to'=>'2016','highest_level'=>'Graduated','year_graduated'=>'2016','honors'=>'N/A']],
        'references'=>array_fill(0,3,['name'=>'Reference Person','address'=>'Davao City','telephone_no'=>'09171234567']),
        'questionnaire'=>array_fill_keys(PdsSubmissionService::QUESTIONS,'0'),
        'gov_id'=>['id_type'=>'Passport','id_no'=>'P1234567','date_place_issuance'=>'Davao City, January 2026']];
}

function completePdsRequest(\App\Models\Employee $employee, array $overrides = []): array
{
    // Existing workflow tests now submit complete PDS fixtures instead of partial updates.
    if (!$employee->profile_picture) $employee->forceFill(['profile_picture'=>'fixture-photo.png'])->save();
    if (!$employee->e_signature_path) $employee->forceFill(['e_signature_path'=>'fixture-signature.png'])->save();
    $year = (int) ($overrides['year'] ?? now()->year);
    $draft = app(\App\Services\PdsSnapshotService::class)->draftForYear($employee, $year);
    $payload = completePdsPayload();
    $payload['personal']['email_address'] = $employee->notification_email ?: 'employee'.$employee->id.'@example.test';
    foreach (['personal'=>'pdsPersonal','family'=>'pdsFamily','gov_id'=>'pdsGovId','questionnaire'=>'pdsQuestionnaire'] as $prefix=>$relation) {
        $current = $draft->{$relation}?->toArray() ?? [];
        $payload[$prefix] = array_replace($payload[$prefix], array_filter($current, fn ($value)=>filled($value)));
    }
    foreach (['children'=>'pdsChildren','education'=>'pdsEducation','eligibility'=>'pdsEligibilities','work_experience'=>'pdsWorkExperiences','voluntary'=>'pdsVoluntaryWorks','training'=>'pdsTrainings','others'=>'pdsOthers','references'=>'pdsReferences'] as $prefix=>$relation) {
        $rows = array_key_exists($prefix,$overrides) ? $overrides[$prefix] : ($draft->{$relation}->isNotEmpty() ? $draft->{$relation}->toArray() : ($payload[$prefix] ?? []));
        if (!$rows) {
            if (in_array($prefix,PdsSubmissionService::OPTIONAL_LISTS,true)) $payload['pds_na'][]=$prefix;
            $payload[$prefix]=[]; continue;
        }
        $payload['pds_na']=array_values(array_diff($payload['pds_na'],[$prefix]));
        $payload[$prefix]=array_map(function ($row) use($prefix) {
            $defaults=array_fill_keys(PdsSubmissionService::FIELDS[$prefix],'N/A');
            if ($prefix==='work_experience') $defaults=array_replace($defaults,['date_from'=>'2024-01-01','position_title'=>'Officer','company'=>'Agency','monthly_salary'=>'1234.50','appointment_status'=>'Permanent','is_gov_service'=>0]);
            if ($prefix==='children') $defaults=['fullname'=>'Test Child','date_of_birth'=>'2020-01-01'];
            if ($prefix==='references') $defaults=['name'=>'Reference Person','address'=>'Davao City','telephone_no'=>'09171234567'];
            if ($prefix==='eligibility') $defaults['title']='Professional';
            if ($prefix==='voluntary') $defaults['organization_name']='Test Organization';
            if ($prefix==='training') $defaults['title']='Test Training';
            if ($prefix==='others') $defaults['type']='Skill';
            foreach ($defaults as $field=>$value) {
                if (blank($row[$field] ?? null) && $value === 'N/A') $row[$field] = 'N/A';
            }
            return array_replace($defaults,$row);
        },$rows);
        unset($overrides[$prefix]);
    }
    $payload=array_replace_recursive($payload,$overrides);
    if (!$draft->profile_picture && !isset($payload['pds_photo'])) {
        if (!str_contains(str_replace('\\','/', \Illuminate\Support\Facades\Storage::disk('public_uploads')->path('')), '/framework/testing/')) \Illuminate\Support\Facades\Storage::fake('public_uploads');
        $payload['pds_photo']=\Illuminate\Http\UploadedFile::fake()->image('pds-photo.png');
    }
    if (!$draft->e_signature_path && !$draft->pdsGovId?->signature_path && !isset($payload['pds_signature'])) {
        if (!str_contains(str_replace('\\','/', \Illuminate\Support\Facades\Storage::disk('signatures')->path('')), '/framework/testing/')) \Illuminate\Support\Facades\Storage::fake('signatures');
        $payload['pds_signature']=\Illuminate\Http\UploadedFile::fake()->image('signature.png');
    }
    $payload['pds_na']=array_values(array_unique($payload['pds_na']));
    return $payload;
}
