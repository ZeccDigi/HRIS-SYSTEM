<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PdsSubmissionService
{
    public const RELATIONS = ['personal'=>'pdsPersonal','family'=>'pdsFamily','children'=>'pdsChildren','education'=>'pdsEducation','eligibility'=>'pdsEligibilities','work_experience'=>'pdsWorkExperiences','voluntary'=>'pdsVoluntaryWorks','training'=>'pdsTrainings','others'=>'pdsOthers','references'=>'pdsReferences','questionnaire'=>'pdsQuestionnaire','gov_id'=>'pdsGovId'];
    public const FIELDS = [
        'personal' => ['surname','firstname','middlename','name_extension','date_of_birth','place_of_birth','sex','civil_status','height_m','weight_kg','blood_type','pagibig_id_no','philhealth_no','sss_no','tin_no','agency_employee_no','umid_no','philsys_no','citizenship','citizenship_type','citizenship_country','res_house_no','res_street','res_subdivision','res_region','res_province','res_city','res_barangay','res_zip_code','perm_house_no','perm_street','perm_subdivision','perm_region','perm_province','perm_city','perm_barangay','perm_zip_code','telephone_no','mobile_no','email_address'],
        'family' => ['spouse_surname','spouse_firstname','spouse_middlename','spouse_extension','spouse_occupation','spouse_employer','spouse_business_address','spouse_telephone_no','father_surname','father_firstname','father_middlename','father_extension','mother_maiden_surname','mother_firstname','mother_middlename'],
        'children' => ['fullname','date_of_birth'],
        'education' => ['level','school_name','course','period_from','period_to','year_graduated','honors'],
        'eligibility' => ['title','rating','date_of_exam'],
        'work_experience' => ['date_from','date_to','position_title','company','monthly_salary','salary_grade','salary_step','salary_schedule_year','appointment_status','is_gov_service'],
        'voluntary' => ['organization_name','date_from','date_to','number_of_hours','position'],
        'training' => ['title','date_from','date_to'],
        'others' => ['type','description'],
        'references' => ['name','address','telephone_no'],
        'gov_id' => ['id_type','id_no','date_place_issuance'],
    ];
    public const SECTIONS = ['personal'=>'Personal Information','family'=>'Family Background','children'=>'Family Background','education'=>'Educational Background','eligibility'=>'Civil Service Eligibility','work_experience'=>'Work Experience','voluntary'=>'Voluntary Work','training'=>'Training','others'=>'Other Information','references'=>'References','questionnaire'=>'References','gov_id'=>'References'];
    public const OPTIONAL_LISTS = ['children','eligibility','work_experience','voluntary','training','others','references'];
    public const DUPLICATE_KEYS = [
        'children' => ['fullname', 'date_of_birth'],
        'education' => ['level', 'school_name', 'course', 'period_from', 'period_to', 'year_graduated'],
        'eligibility' => ['title', 'rating', 'date_of_exam'],
        'work_experience' => ['position_title', 'company', 'date_from', 'date_to'],
        'voluntary' => ['organization_name', 'date_from', 'date_to', 'position'],
        'training' => ['title', 'date_from', 'date_to'],
        'others' => ['type', 'description'],
        'references' => ['name', 'address', 'telephone_no'],
    ];
    public const QUESTIONS = ['q34_a','q34_b','q35_a','q35_b','q36','q37','q38_a','q38_b','q39','q40_a','q40_b','q40_c'];
    public const ESSENTIAL = ['personal.surname','personal.firstname','personal.date_of_birth','personal.place_of_birth','personal.sex','personal.civil_status','personal.height_m','personal.weight_kg','personal.blood_type','personal.citizenship','personal.res_region','personal.res_province','personal.res_city','personal.res_barangay','personal.res_zip_code','personal.perm_region','personal.perm_province','personal.perm_city','personal.perm_barangay','personal.perm_zip_code','personal.mobile_no','personal.email_address','gov_id.id_type','gov_id.id_no','gov_id.date_place_issuance'];

    public static function filesDiffer(string $disk, ?string $old, ?string $new): bool
    {
        if ($old === $new || (blank($old) && blank($new))) return false;
        if (blank($old) || blank($new)) return true;
        $storage = \Illuminate\Support\Facades\Storage::disk($disk);
        if (!$storage->exists($old) || !$storage->exists($new)) return true;
        return hash('sha256', $storage->get($old)) !== hash('sha256', $storage->get($new));
    }

    public function validate(Request $request, Employee $employee): array
    {
        $request->validate(['pds_na' => 'sometimes|array', 'pds_na.*' => 'string|max:150']);
        $shape = [];
        foreach (array_keys(self::FIELDS) as $group) $shape[$group] = 'sometimes|array';
        $shape['questionnaire'] = 'sometimes|array';
        foreach (['children','education','eligibility','work_experience','voluntary','training','others','references'] as $group) $shape[$group.'.*'] = 'array';
        $request->validate($shape);
        $plainForm = !$request->has('pds_na');
        $na = array_values(array_unique($request->input('pds_na', [])));
        if ($plainForm) foreach (self::OPTIONAL_LISTS as $group) {
            $rows = $request->input($group, []);
            $hasRecord = collect($rows)->contains(fn ($row) => collect($row)->except(['id','employee_id','created_at','updated_at','is_gov_service','hr_salary_assignment','type','_formRowKey'])->contains(fn ($value) => is_scalar($value) && filled($value) && !in_array(strtoupper(trim((string)$value)), ['NA','N/A'], true)));
            $hasUpload = collect(\Illuminate\Support\Arr::flatten($request->file($group, [])))->contains(fn ($file) => $file instanceof \Illuminate\Http\UploadedFile);
            if (!$hasRecord && !$hasUpload) $na[] = $group;
        }
        $na = array_values(array_filter($na, fn ($key) => !str_contains($key, '.') || !in_array(explode('.', $key)[0], $na, true)));
        $essential = self::ESSENTIAL;
        if (strtolower(trim((string) $request->input('personal.civil_status'))) === 'married') {
            $essential[] = 'family.spouse_surname';
            $essential[] = 'family.spouse_firstname';
        }

        $allowed = self::OPTIONAL_LISTS;
        foreach (self::FIELDS as $prefix=>$fields) {
            if (in_array($prefix, ['personal','family','gov_id'], true)) {
                foreach ($fields as $field) if (!in_array("$prefix.$field", $essential, true)) $allowed[] = "$prefix.$field";
            } else {
                foreach (array_keys($request->input($prefix, [])) as $index) foreach ($fields as $field) {
                    if (in_array($prefix, ['references','children'], true) || in_array($field, ['level','school_name','title','position_title','company','organization_name','type','description','is_gov_service'], true)) continue;
                    $allowed[] = "$prefix.$index.$field";
                }
            }
        }
        if (array_diff($na, $allowed)) throw ValidationException::withMessages(['pds_na'=>'Choose N/A only for fields that allow it.']);
        $errors = [];
        $require = function ($key, $label, $allowNa = true) use (&$errors, $request, &$na, $plainForm) {
            $value = $request->input($key);
            if (is_array($value) || is_object($value)) { $errors[$key] = "$label must be a single value."; return; }
            if ($allowNa && in_array(strtoupper(trim((string)$value)), ['NA', 'N/A'], true) && !in_array($key, $na, true)) $na[] = $key;
            if ($allowNa && $plainForm && blank($value) && !in_array($key, $na, true)) $na[] = $key;
            if ($allowNa && in_array($key, $na, true)) { return; }
            if (blank($value) || (!$allowNa && in_array(strtoupper(trim((string)$value)), ['NA','N/A'], true))) $errors[$key] = "$label is required. Complete it".($allowNa ? ' or mark N/A.' : '.');
        };
        foreach (['personal','family','gov_id'] as $prefix) foreach (self::FIELDS[$prefix] as $field) {
            $sectionLabel = $prefix === 'gov_id' ? 'Government ID' : self::SECTIONS[$prefix];
            $require("$prefix.$field", $sectionLabel.': '.str_replace('_',' ',$field), !in_array("$prefix.$field", $essential, true));
        }
        foreach (['children','education','eligibility','work_experience','voluntary','training','others','references'] as $prefix) {
            if (in_array($prefix, $na, true)) { $request->merge([$prefix=>[]]); continue; }
            $rows = $request->input($prefix, []);
            if ($prefix === 'references') {
                $rows = array_values(array_filter(is_array($rows) ? $rows : [], fn ($row) => collect($row)->only(self::FIELDS['references'])->contains(fn ($value) => is_scalar($value) && filled($value) && !in_array(strtoupper(trim((string)$value)), ['NA','N/A'], true))));
                $request->merge(['references' => $rows]);
                if ($rows === []) {
                    continue;
                }
            } elseif (!is_array($rows) || count($rows) < 1) {
                $errors[$prefix] = self::SECTIONS[$prefix].': Complete at least one record'.(in_array($prefix, self::OPTIONAL_LISTS, true) ? ' or select Not applicable.' : '.');
                continue;
            }
            $seenSignatures = [];
            $keyFields = self::DUPLICATE_KEYS[$prefix] ?? [];
            foreach ($rows as $index=>$row) {
                if ($prefix !== 'references') {
                    foreach (self::FIELDS[$prefix] as $field) {
                        $key = "$prefix.$index.$field";
                        $allowNa = in_array($key, $allowed, true);
                        $require($key, self::SECTIONS[$prefix].' row '.($index+1).': '.str_replace('_',' ',$field), $allowNa);
                    }
                }
                if ($keyFields !== [] && is_array($row)) {
                    $parts = array_map(fn ($f) => strtolower(trim((string) ($row[$f] ?? ''))), $keyFields);
                    $hasNonEmpty = collect($parts)->contains(fn ($v) => $v !== '' && !in_array($v, ['na', 'n/a'], true));
                    if ($hasNonEmpty) {
                        $sig = implode('|', $parts);
                        if (isset($seenSignatures[$sig])) {
                            $errors["$prefix.$index"] = self::SECTIONS[$prefix].' row '.($index + 1).': duplicate record matches row '.$seenSignatures[$sig].'.';
                        } else {
                            $seenSignatures[$sig] = $index + 1;
                        }
                    }
                }
            }
        }
        $details = ['q34_details'=>['q34_a','q34_b'],'q35_details'=>['q35_a'],'q35_date_filed'=>['q35_b'],'q35_status'=>['q35_b'],'q36_details'=>['q36'],'q37_details'=>['q37'],'q38_a_details'=>['q38_a'],'q38_b_details'=>['q38_b'],'q39_details'=>['q39'],'q40_a_details'=>['q40_a'],'q40_b_details'=>['q40_b'],'q40_c_details'=>['q40_c']];
        foreach (self::QUESTIONS as $question) {
            if (!in_array($request->input("questionnaire.$question"), ['0','1',0,1,false,true], true)) $errors["questionnaire.$question"] = 'Declaration: answer '.strtoupper(str_replace('_',' ',$question)).' Yes or No.';
        }
        foreach ($details as $field=>$questions) {
            $yes = collect($questions)->contains(fn ($q)=>in_array($request->input("questionnaire.$q"), ['1',1,true], true));
            if (!$yes) { $data=$request->input('questionnaire',[]); $data[$field] = $field === 'q35_date_filed' ? null : 'N/A'; $request->merge(['questionnaire'=>$data]); }
        }
        if (!$request->hasFile('pds_photo') && blank($employee->profile_picture)) $errors['pds_photo']='Declaration: upload an official photo.';
        if (!$request->hasFile('pds_signature') && blank($employee->pdsGovId?->signature_path) && blank($employee->e_signature_path)) $errors['pds_signature']='Declaration: upload your signature.';
        $request->merge(['pds_na' => $na]);
        if ($errors) throw ValidationException::withMessages($errors);
        $dates = ['personal.date_of_birth'=>'nullable|date|before_or_equal:today', 'questionnaire.q35_date_filed'=>'nullable|date'];
        foreach (['children'=>['date_of_birth'], 'eligibility'=>['date_of_exam','license_validity'], 'work_experience'=>['date_from','date_to'], 'voluntary'=>['date_from','date_to'], 'training'=>['date_from','date_to']] as $group=>$fields) {
            foreach ($request->input($group, []) as $i=>$row) foreach ($fields as $field) {
                if (!in_array("$group.$i.$field", $na, true)) $dates["$group.$i.$field"] = 'nullable|date';
            }
        }
        $request->validate($dates);

        foreach ($na as $key) {
            if (in_array($key, self::OPTIONAL_LISTS, true)) continue;
            $data=$request->all(); data_set($data,$key,null); $request->replace($data);
        }
        sort($na);
        return $na;
    }
}
