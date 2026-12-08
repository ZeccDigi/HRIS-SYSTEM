<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Models\Employee;
use App\Models\User;
use App\Models\UtilityOption;
use App\Notifications\PdsUpdatedNotification;
use App\Services\PdsExcelExporter;
use App\Services\PdsPdfExporter;
use App\Services\PdsSnapshotService;
use App\Support\PdsFormatter;
use App\Support\UtilityOptionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdsController extends Controller
{
    public function index(): View
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(403, 'User is not linked to an employee record.');
        }

        $employee->load([
            'pdsPersonal', 'pdsFamily', 'pdsChildren', 'pdsEducation',
            'pdsEligibilities', 'pdsWorkExperiences', 'pdsVoluntaryWorks',
            'pdsTrainings', 'pdsOthers', 'pdsQuestionnaire', 'pdsReferences', 'pdsGovId',
            'pdsSectionReviews',
        ]);

        return view('pds.index', compact('employee'));
    }

    public function download(Request $request, PdsPdfExporter $exporter, PdsSnapshotService $snapshots): Response|RedirectResponse
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404);
        }

        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $employee = $snapshots->employeeForYear($employee, $selectedYear);

        try {
            return $exporter->download($employee, $request->boolean('print') ? 'inline' : 'attachment');
        } catch (\Throwable $e) {
            return redirect()
                ->route('pds.print')
                ->with('error', 'Could not generate the downloadable PDS PDF. You can still use Print / Save PDF from this preview. '.$e->getMessage());
        }
    }

    public function downloadExcel(Request $request, PdsExcelExporter $exporter, PdsSnapshotService $snapshots): BinaryFileResponse|RedirectResponse
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404);
        }

        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $employee = $snapshots->employeeForYear($employee, $selectedYear);

        try {
            return $exporter->download($employee);
        } catch (\Throwable $e) {
            return redirect()
                ->route('pds.index')
                ->with('error', 'Could not generate Excel PDS. '.$e->getMessage());
        }
    }

    public function print(Request $request, PdsSnapshotService $snapshots): View|RedirectResponse
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404);
        }

        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $pdsYears = $snapshots->yearsFor($employee);
        $employee = $snapshots->employeeForYear($employee, $selectedYear);

        return view('pds.print-2025', compact('employee', 'selectedYear', 'pdsYears'));
    }

    public function printClean(Request $request, PdsSnapshotService $snapshots): View|RedirectResponse
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404);
        }

        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $pdsYears = $snapshots->yearsFor($employee);
        $employee = $snapshots->employeeForYear($employee, $selectedYear);

        return view('pds.print-clean-2025', compact('employee', 'selectedYear', 'pdsYears'));
    }

    public function printForHr(Request $request, Employee $employee, PdsSnapshotService $snapshots): View
    {
        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $pdsYears = $snapshots->yearsFor($employee);
        $liveEmployee = $employee;
        $employee = $snapshots->draftForYear($liveEmployee, $selectedYear);

        $isHrPreview = true;
        $backUrl = route('employees.show', ['employee' => $employee, 'tab' => 'pds', 'pds_year' => $selectedYear]);
        if (in_array($request->query('documents_tab'), ['pending-pds','all-pds'], true)) $backUrl = route('hr.documents.index', ['tab'=>$request->query('documents_tab'),'year'=>$selectedYear]);
        $pendingPdsReviewCount = $employee->pdsSectionReviews->where('status', 'pending')->count();

        return view('pds.print-2025', compact('employee', 'isHrPreview', 'backUrl', 'pendingPdsReviewCount', 'selectedYear', 'pdsYears'));
    }

    /**
     * Streams the selected PDS record for HR review in the browser PDF viewer.
     */
    public function downloadForHr(
        Request $request,
        Employee $employee,
        PdsPdfExporter $exporter,
        PdsSnapshotService $snapshots
    ): Response|RedirectResponse {
        $selectedYear = (int) $request->query('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);

        $employee = $snapshots->employeeForYear($employee, $selectedYear, false);

        try {
            return $exporter->download($employee, 'inline');
        } catch (\Throwable $e) {
            return redirect()
                ->route('employees.pds.print', ['employee' => $employee, 'year' => $selectedYear])
                ->with('error', 'Could not generate the PDS PDF. You can still use the form preview. '.$e->getMessage());
        }
    }

    public function edit(PdsSnapshotService $snapshots): View
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404, 'Employee record not found for this user.');
        }

        $selectedYear = (int) request('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $pdsYears = $snapshots->yearsFor($employee);
        $isPdsArchived = $snapshots->isArchivedForYear($employee, $selectedYear);
        if ($selectedYear === (int) now()->year && !$isPdsArchived) {
            app(\App\Services\EmployeeSalaryService::class)->prefillMissingContacts($employee);
            app(\App\Services\EmployeeSalaryService::class)->prefillMissingEmployment($employee);
            $employee->refresh();
        }
        $employee = $snapshots->draftForYear($employee, $selectedYear);

        $employee->loadMissing([
            'pdsPersonal', 'pdsFamily', 'pdsChildren', 'pdsEducation',
            'pdsEligibilities', 'pdsWorkExperiences', 'pdsVoluntaryWorks',
            'pdsTrainings', 'pdsOthers', 'pdsQuestionnaire', 'pdsReferences', 'pdsGovId',
            'pdsSectionReviews',
        ]);

        UtilityOptionRegistry::ensureDefaults();

        $utilityOptionSets = [
            'name_extensions' => UtilityOption::listFor('name_extensions', null, $employee->pdsPersonal?->name_extension),
            'civil_statuses' => UtilityOption::listFor('civil_statuses', null, $employee->pdsPersonal?->civil_status),
            'blood_types' => UtilityOption::listFor('blood_types', null, $employee->pdsPersonal?->blood_type),
            'citizenship_types' => UtilityOption::listFor('citizenship_types', null, $employee->pdsPersonal?->citizenship_type),
            'countries' => UtilityOption::listFor('countries', null, $employee->pdsPersonal?->citizenship_country),
            'education_levels' => UtilityOption::listFor('education_levels'),
            'highest_levels' => UtilityOption::listFor('highest_levels'),
            'eligibility_titles' => UtilityOption::listFor('eligibility_titles'),
            'salary_grades' => UtilityOption::listFor('salary_grades'),
            'step_increments' => UtilityOption::listFor('step_increments'),
            'appointment_statuses' => UtilityOption::listFor('appointment_statuses'),
            'government_service_options' => UtilityOption::listFor('government_service_options'),
            'government_id_types' => UtilityOption::listFor('government_id_types', null, $employee->pdsGovId?->id_type),
        ];

        $locationOptionSets = [
            'countries' => UtilityOption::listFor('countries', null, $employee->pdsPersonal?->citizenship_country)->values(),
            'ph_regions' => UtilityOption::query()->active()->forGroup('ph_regions')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_provinces' => UtilityOption::query()->active()->forGroup('ph_provinces')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_cities' => UtilityOption::query()->active()->forGroup('ph_cities')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_barangays' => UtilityOption::query()->active()->forGroup('ph_barangays')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
        ];

        $cityZipCodes = $this->cityZipCodes();

        $pdsReviewChangedInputNames = $this->pdsReviewChangedInputNames($employee);
        $pdsRemarkHistory = \Illuminate\Support\Facades\Schema::hasTable('document_remark_histories')
            ? \App\Models\DocumentRemarkHistory::with('reviewer')
                ->where('employee_id', $employee->id)
                ->where('document_type', 'pds')
                ->where('record_year', $selectedYear)
                ->latest()
                ->get()
            : collect();
        return view('pds.edit', compact('employee', 'utilityOptionSets', 'locationOptionSets', 'cityZipCodes', 'selectedYear', 'pdsYears', 'pdsReviewChangedInputNames', 'isPdsArchived', 'pdsRemarkHistory'));
    }

    public function showForHr(Employee $employee, PdsSnapshotService $snapshots): View
    {
        $selectedYear = (int) request('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 404);
        $pdsYears = $snapshots->yearsFor($employee);
        $employee = $snapshots->draftForYear($employee, $selectedYear);
        $employee->loadMissing([
            'user',
            'pdsPersonal', 'pdsFamily', 'pdsChildren', 'pdsEducation',
            'pdsEligibilities', 'pdsWorkExperiences', 'pdsVoluntaryWorks',
            'pdsTrainings', 'pdsOthers', 'pdsQuestionnaire', 'pdsReferences', 'pdsGovId',
            'pdsSectionReviews',
        ]);

        UtilityOptionRegistry::ensureDefaults();

        $utilityOptionSets = [
            'name_extensions' => UtilityOption::listFor('name_extensions', null, $employee->pdsPersonal?->name_extension),
            'civil_statuses' => UtilityOption::listFor('civil_statuses', null, $employee->pdsPersonal?->civil_status),
            'blood_types' => UtilityOption::listFor('blood_types', null, $employee->pdsPersonal?->blood_type),
            'citizenship_types' => UtilityOption::listFor('citizenship_types', null, $employee->pdsPersonal?->citizenship_type),
            'countries' => UtilityOption::listFor('countries', null, $employee->pdsPersonal?->citizenship_country),
            'education_levels' => UtilityOption::listFor('education_levels'),
            'highest_levels' => UtilityOption::listFor('highest_levels'),
            'eligibility_titles' => UtilityOption::listFor('eligibility_titles'),
            'salary_grades' => UtilityOption::listFor('salary_grades'),
            'step_increments' => UtilityOption::listFor('step_increments'),
            'appointment_statuses' => UtilityOption::listFor('appointment_statuses'),
            'government_service_options' => UtilityOption::listFor('government_service_options'),
            'government_id_types' => UtilityOption::listFor('government_id_types', null, $employee->pdsGovId?->id_type),
        ];

        $locationOptionSets = [
            'countries' => UtilityOption::listFor('countries', null, $employee->pdsPersonal?->citizenship_country)->values(),
            'ph_regions' => UtilityOption::query()->active()->forGroup('ph_regions')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_provinces' => UtilityOption::query()->active()->forGroup('ph_provinces')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_cities' => UtilityOption::query()->active()->forGroup('ph_cities')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
            'ph_barangays' => UtilityOption::query()->active()->forGroup('ph_barangays')->orderBy('sort_order')->orderBy('label')->get(['label', 'value', 'parent_value']),
        ];

        $cityZipCodes = $this->cityZipCodes();
        $isReadOnly = true;
        $pdsReviewUpdates = $this->pdsReviewUpdates($employee);
        $pdsReviewChangedInputNames = $this->pdsReviewChangedInputNames($employee);
        $pdsRemarkHistory = \Illuminate\Support\Facades\Schema::hasTable('document_remark_histories')
            ? \App\Models\DocumentRemarkHistory::with('reviewer')
                ->where('employee_id', $employee->id)
                ->where('document_type', 'pds')
                ->where('record_year', $selectedYear)
                ->latest()
                ->get()
            : collect();

        return view('pds.edit', compact('employee', 'utilityOptionSets', 'locationOptionSets', 'cityZipCodes', 'isReadOnly', 'pdsReviewUpdates', 'pdsReviewChangedInputNames', 'selectedYear', 'pdsYears', 'pdsRemarkHistory'));
    }

    public function update(Request $request, PdsSnapshotService $snapshots): RedirectResponse
    {
        $employee = Auth::user()->employee;

        if (! $employee) {
            abort(404);
        }

        $request->validate(['year' => ['nullable', 'integer']]);
        $selectedYear = (int) $request->input('year', now()->year);
        abort_unless($snapshots->hasYear($employee, $selectedYear), 422, 'Select a year within the employee service period.');
        abort_if($snapshots->isArchivedForYear($employee, $selectedYear), 409, 'This PDS year is archived. HR must restore it before editing.');

        $draft = $snapshots->draftForYear($employee, $selectedYear);
        $naFields = app(\App\Services\PdsSubmissionService::class)->validate($request, $draft);

        $personal = $request->input('personal', []);
        if (array_key_exists('email_address', $personal)) {
            $personal['email_address'] = strtolower(trim((string) $personal['email_address']));
            $request->merge(['personal' => $personal]);
        }
        if (array_key_exists('height_m', $personal)) {
            $personal['height_m'] = PdsFormatter::heightCm($personal['height_m'], '');
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['mobile_no'])) {
            $digits = substr(preg_replace('/\D/', '', (string) $personal['mobile_no']), 0, 11);
            $personal['mobile_no'] = strlen($digits) === 11
                ? substr($digits, 0, 4).'-'.substr($digits, 4, 3).'-'.substr($digits, 7, 4)
                : $personal['mobile_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['philhealth_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['philhealth_no']);
            $personal['philhealth_no'] = strlen($digits) === 12
                ? substr($digits, 0, 2).'-'.substr($digits, 2, 9).'-'.substr($digits, 11, 1)
                : $personal['philhealth_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['pagibig_id_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['pagibig_id_no']);
            $personal['pagibig_id_no'] = strlen($digits) === 12
                ? substr($digits, 0, 4).'-'.substr($digits, 4, 4).'-'.substr($digits, 8, 4)
                : $personal['pagibig_id_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['umid_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['umid_no']);
            $personal['umid_no'] = strlen($digits) === 12
                ? substr($digits, 0, 4).'-'.substr($digits, 4, 7).'-'.substr($digits, 11, 1)
                : $personal['umid_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['sss_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['sss_no']);
            $personal['sss_no'] = strlen($digits) === 10
                ? substr($digits, 0, 2).'-'.substr($digits, 2, 7).'-'.substr($digits, 9, 1)
                : $personal['sss_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['philsys_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['philsys_no']);
            $personal['philsys_no'] = strlen($digits) === 16
                ? substr($digits, 0, 4).'-'.substr($digits, 4, 4).'-'.substr($digits, 8, 4).'-'.substr($digits, 12, 4)
                : $personal['philsys_no'];
            $request->merge(['personal' => $personal]);
        }

        if (! empty($personal['tin_no'])) {
            $digits = preg_replace('/\D/', '', (string) $personal['tin_no']);
            $personal['tin_no'] = strlen($digits) === 12
                ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6, 3).'-'.substr($digits, 9, 3)
                : $personal['tin_no'];
            $request->merge(['personal' => $personal]);
        }

        $request->merge(['work_experience' => collect($request->input('work_experience', []))->map(function ($row) {
            if (isset($row['monthly_salary']) && is_string($row['monthly_salary'])) $row['monthly_salary'] = str_replace(',', '', $row['monthly_salary']);
            $row['is_gov_service'] = $row['is_gov_service'] ?? 0;
            return $row;
        })->all()]);
        $request->validate([
            'personal.surname' => 'nullable|string',
            'personal.firstname' => 'nullable|string',
            'personal.middlename' => 'nullable|string',
            'personal.name_extension' => 'nullable|string',
            'personal.date_of_birth' => 'nullable|date',
            'personal.place_of_birth' => 'nullable|string',
            'personal.sex' => 'nullable|string',
            'personal.civil_status' => 'nullable|string',
            'personal.height_m' => 'nullable|string',
            'personal.weight_kg' => 'nullable|string',
            'personal.blood_type' => 'nullable|string',
            'personal.gsis_id_no' => 'nullable|string',
            'personal.pagibig_id_no' => ['nullable', 'regex:/^\d{4}-\d{4}-\d{4}$/'],
            'personal.philhealth_no' => ['nullable', 'regex:/^\d{2}-\d{9}-\d$/'],
            'personal.sss_no' => ['nullable', 'regex:/^\d{2}-\d{7}-\d$/'],
            'personal.tin_no' => ['nullable', 'regex:/^\d{3}-\d{3}-\d{3}-\d{3}$/'],
            'personal.agency_employee_no' => 'nullable|string',
            'personal.umid_no' => ['nullable', 'regex:/^\d{4}-\d{7}-\d$/'],
            'personal.philsys_no' => ['nullable', 'regex:/^\d{4}-\d{4}-\d{4}-\d{4}$/'],
            'personal.citizenship' => 'nullable|string',
            'personal.citizenship_type' => 'nullable|string',
            'personal.citizenship_country' => 'nullable|string',
            'personal.res_house_no' => 'nullable|string',
            'personal.res_street' => 'nullable|string',
            'personal.res_subdivision' => 'nullable|string',
            'personal.res_region' => 'nullable|string',
            'personal.res_barangay' => 'nullable|string',
            'personal.res_city' => 'nullable|string',
            'personal.res_province' => 'nullable|string',
            'personal.res_zip_code' => 'nullable|string',
            'personal.perm_house_no' => 'nullable|string',
            'personal.perm_street' => 'nullable|string',
            'personal.perm_subdivision' => 'nullable|string',
            'personal.perm_region' => 'nullable|string',
            'personal.perm_barangay' => 'nullable|string',
            'personal.perm_city' => 'nullable|string',
            'personal.perm_province' => 'nullable|string',
            'personal.perm_zip_code' => 'nullable|string',
            'personal.telephone_no' => 'nullable|string',
            'personal.mobile_no' => ['nullable', 'regex:/^09\d{2}-\d{3}-\d{4}$/'],
            'personal.email_address' => $selectedYear === (int) now()->year
                ? ['sometimes', 'required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('employees', 'notification_email')->ignore($employee->id)]
                : ['nullable', 'email', 'max:255'],
            'family.spouse_surname' => 'nullable|string',
            'family.spouse_firstname' => 'nullable|string',
            'family.spouse_middlename' => 'nullable|string|max:255',
            'family.spouse_employer' => 'nullable|string|max:255',
            'family.spouse_business_address' => 'nullable|string|max:255',
            'family.spouse_telephone_no' => 'nullable|string|max:255',
            'family.spouse_extension' => 'nullable|string',
            'family.father_surname' => 'nullable|string|max:255',
            'family.father_firstname' => 'nullable|string|max:255',
            'family.father_middlename' => 'nullable|string|max:255',
            'family.father_extension' => 'nullable|string|max:50',
            'family.mother_maiden_surname' => 'nullable|string|max:255',
            'family.mother_firstname' => 'nullable|string|max:255',
            'family.mother_middlename' => 'nullable|string|max:255',
            'children.*.fullname' => 'required_with:children.*.date_of_birth|nullable|string',
            'children.*.date_of_birth' => 'required_with:children.*.fullname|nullable|date|before_or_equal:today',
            'education.*.level' => 'required_with:education.*.school_name|nullable|string',
            'education.*.school_name' => 'nullable|string',
            'eligibility.*.title' => 'nullable|string',
            'work_experience.*.position_title' => 'nullable|string',
            'work_experience.*.company' => 'nullable|string',
            'work_experience.*.date_to' => 'nullable|date|after_or_equal:work_experience.*.date_from',
            'work_experience.*.hr_salary_assignment' => 'nullable|boolean',
            'work_experience.*.is_gov_service' => 'nullable|boolean',
            'work_experience' => 'nullable|array',
            'work_experience.*.salary_step' => 'nullable|string|max:50',
            'work_experience.*.salary_schedule_year' => 'nullable|integer|min:2000|max:2100',
            'work_experience.*.monthly_salary' => 'nullable|numeric|min:0|max:99999999.99',
            'training.*.title' => 'nullable|string',
            'training.*.attachment' => 'nullable|file|mimes:pdf|max:20480',
            'others.*.type' => 'nullable|in:Skill,Distinction,Membership',
            'others.*.description' => 'nullable|string',
            'references.*.name' => 'nullable|string',
            'references.*.telephone_no' => 'nullable|string',
            'questionnaire' => 'nullable|array',
            'gov_id.id_type' => 'nullable|string',
            'gov_id.id_no' => 'nullable|string',
            'gov_id.date_place_issuance' => 'nullable|string',
            'pds_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'pds_signature' => 'nullable|image|mimes:png|max:2048',
        ], [
            'education.*.level.required_with' => 'The Level field (e.g., Elementary, Secondary, College) is required when a School Name is provided in Educational Background.',
            'personal.pagibig_id_no.regex' => 'The PAG-IBIG ID number must be 12 digits in this format: 0000-0000-0000.',
            'personal.philhealth_no.regex' => 'The PhilHealth number must be 12 digits in this format: 01-234567890-1.',
            'personal.umid_no.regex' => 'The UMID ID number must be 12 digits in this format: 0000-0000000-0.',
            'personal.sss_no.regex' => 'The SSS number must be 10 digits in this format: 00-0000000-0.',
            'personal.philsys_no.regex' => 'The PhilSys Card Number must be 16 digits in this format: 0000-0000-0000-0000.',
            'personal.tin_no.regex' => 'The TIN must be 12 digits in this format: 000-000-000-000.',
        ]);

        $request->merge(['work_experience' => app(\App\Services\SalaryScheduleService::class)->normalizeWorkRows($request->input('work_experience', []))]);
        $employee = $snapshots->draftForYear($employee, $selectedYear);
        $baseline = $snapshots->employeeForYear($employee, $selectedYear);
        $changedFieldsBySection = $this->changedFieldsBySection($baseline, $request);
        foreach (\App\Services\PdsSubmissionService::SECTIONS as $prefix => $section) {
            $oldNa = array_values(array_filter($baseline->pds_na_fields ?? [], fn ($key) => $key === $prefix || str_starts_with($key, $prefix.'.')));
            $newNa = array_values(array_filter($naFields, fn ($key) => $key === $prefix || str_starts_with($key, $prefix.'.')));
            foreach ($newNa as $key) {
                $parts = explode('.', $key); $relation = \App\Services\PdsSubmissionService::RELATIONS[array_shift($parts)] ?? null;
                if ($relation && $parts && in_array(strtoupper(trim((string)data_get($baseline, $relation.'.'.implode('.', $parts)))), ['NA','N/A'], true)) $oldNa[] = $key;
            }
            $oldNa = array_values(array_unique($oldNa));
            sort($oldNa); sort($newNa);
            if ($oldNa !== $newNa) $changedFieldsBySection[$section][] = '_not_applicable';
        }
        if (!$request->hasFile('pds_photo') && \App\Services\PdsSubmissionService::filesDiffer('public_uploads', $baseline->profile_picture, $employee->profile_picture)) $changedFieldsBySection['Personal Information'][] = 'pds_photo';
        if (!$request->hasFile('pds_signature') && \App\Services\PdsSubmissionService::filesDiffer('signatures', $baseline->pdsGovId?->signature_path ?? $baseline->e_signature_path, $employee->pdsGovId?->signature_path ?? $employee->e_signature_path)) $changedFieldsBySection['References'][] = 'gov_id.signature_path';
        foreach ($changedFieldsBySection as $section => &$fields) {
            if (!$fields && !$employee->pdsSectionReviews->contains('section_name', $section)) $fields = ['_initial_submission'];
        }
        unset($fields);
        foreach ($request->input('training', []) as $i => $row) {
            if ($request->hasFile("training.$i.attachment")) $changedFieldsBySection['Training'] = array_values(array_diff($changedFieldsBySection['Training'], ["$i.attachment_path"]));
            if ($this->pdsFileChanged($request, "training.$i.attachment", 'documents', $baseline->pdsTrainings->values()->get($i)?->attachment_path)) $changedFieldsBySection['Training'][] = "$i.attachment_path";
        }
        $hasPdsChanges = collect($changedFieldsBySection)->contains(fn ($fields) => count($fields) > 0);
        $request->merge(['pds_na_fields' => $naFields]);

        if ($selectedYear !== (int) now()->year || $selectedYear !== (int) ($employee->pds_record_year ?? now()->year)) {
            $snapshots->saveHistoricalDraft($employee, $selectedYear, $request, $changedFieldsBySection);
            if ($selectedYear === (int) now()->year && $request->has('personal.email_address')) {
                app(\App\Services\EmployeeEmailService::class)->sync($employee, $request->input('personal.email_address'), true);
            }
            AuditLogListener::logActivity('Update PDS', 'Employees', "Updated {$selectedYear} PDS for employee #{$employee->id}.", Auth::user());
            if ($hasPdsChanges) $this->notifyPdsReviewers($employee, $selectedYear);
            return redirect()->route('pds.edit', ['year' => $selectedYear])->with('success', "{$selectedYear} PDS saved for HR review.");
        }

        DB::transaction(function () use ($employee, $request, $changedFieldsBySection, $snapshots, $naFields) {
            $employee->lockForUpdate()->findOrFail($employee->id);
            $employee->forceFill(['pds_record_year' => (int) now()->year])->save();
            $snapshots->ensureApprovedBaseline($employee);
            $employee->forceFill(['pds_na_fields' => $naFields])->save();
            $employee->pdsPersonal()->updateOrCreate(['employee_id' => $employee->id], $request->input('personal', []));
            if ($request->has('personal.email_address')) {
                app(\App\Services\EmployeeEmailService::class)->sync($employee, $request->input('personal.email_address'), true);
            }
            $employee->pdsFamily()->updateOrCreate(['employee_id' => $employee->id], $request->input('family', []));
            $employee->pdsQuestionnaire()->updateOrCreate(['employee_id' => $employee->id], $request->input('questionnaire', []));

            if ($request->hasFile('pds_photo')) {
                $employee->update([
                    'profile_picture' => $request->file('pds_photo')->store('profile_pictures', 'public_uploads'),
                ]);
            }

            $govIdData = $request->input('gov_id', []);
            if ($request->hasFile('pds_signature')) {
                $signaturePath = $request->file('pds_signature')->store('employee-signatures', 'signatures');
                $govIdData['signature_path'] = $signaturePath;
                $employee->update(['e_signature_path' => $signaturePath]);
            }

            $employee->pdsGovId()->updateOrCreate(['employee_id' => $employee->id], $govIdData);

            $employee->pdsChildren()->delete();
            foreach ($request->input('children', []) as $child) {
                if (! empty($child['fullname'])) {
                    $employee->pdsChildren()->create($child);
                }
            }

            $employee->pdsEducation()->delete();
            foreach ($request->input('education', []) as $edu) {
                if (! empty($edu['school_name']) && ! empty($edu['level'])) {
                    $employee->pdsEducation()->create($edu);
                }
            }

            $employee->pdsEligibilities()->delete();
            foreach ($request->input('eligibility', []) as $eli) {
                if (! empty($eli['title'])) {
                    $employee->pdsEligibilities()->create($eli);
                }
            }

            $employee->pdsWorkExperiences()->delete();
            foreach ($request->input('work_experience', []) as $work) {
                if (! empty($work['position_title'])) {
                    $employee->pdsWorkExperiences()->create($work);
                }
            }

            $existingTrainingPaths = $employee->pdsTrainings()->pluck('attachment_path')->filter();
            $employee->pdsTrainings()->delete();
            foreach ($request->input('training', []) as $index => $train) {
                if (! empty($train['title'])) {
                    unset($train['attachment_path']);
                    if ($request->hasFile("training.$index.attachment")) {
                        $train['attachment_path'] = $request->file("training.$index.attachment")->store('pds-training-attachments', 'documents');
                    } elseif (! empty($train['existing_attachment_path'])) {
                        abort_unless($existingTrainingPaths->containsStrict($train['existing_attachment_path']), 403);
                        $train['attachment_path'] = $train['existing_attachment_path'];
                    }

                    unset($train['attachment'], $train['existing_attachment_path']);

                    $employee->pdsTrainings()->create($train);
                }
            }

            $employee->pdsVoluntaryWorks()->delete();
            foreach ($request->input('voluntary', []) as $vol) {
                if (! empty($vol['organization_name'])) {
                    $employee->pdsVoluntaryWorks()->create($vol);
                }
            }

            $employee->pdsOthers()->delete();
            foreach ($request->input('others', []) as $other) {
                if (! empty($other['description'])) {
                    $employee->pdsOthers()->create($other);
                }
            }

            $employee->pdsReferences()->delete();
            foreach ($request->input('references', []) as $ref) {
                if (! empty($ref['name'])) {
                    $employee->pdsReferences()->create($ref);
                }
            }

            foreach ($changedFieldsBySection as $sectionName => $changedFields) {
                $this->markPdsSectionChanged($employee, $sectionName, $changedFields);
            }
        });

        $employee->unsetRelations();
        $snapshots->capture($snapshots->employeeForYear($employee, (int) now()->year), (int) now()->year);
        $snapshots->syncLiveDraft($employee, true);

        AuditLogListener::logActivity(
            'Update PDS',
            'Employees',
            'Updated Personal Data Sheet (PDS) for ' . trim(($employee->firstname ?? '') . ' ' . ($employee->lastname ?? '')),
            Auth::user()
        );

        if ($hasPdsChanges) $this->notifyPdsReviewers($employee, $selectedYear);
        return redirect()->route('pds.edit', $request->has('year') ? ['year' => $selectedYear] : [])->with('success', 'Personal Data Sheet successfully updated.');
    }

    private function notifyPdsReviewers(Employee $employee, int $year): void
    {
        // Notify HR users (ADMIN / HRSTAFF) about the selected year's PDS update.
        $hrUsers = User::whereHas('employee', function ($q) {
            $q->whereIn('account_role', ['ADMIN', 'HRSTAFF', 'admin', 'hrstaff', 'hr staff']);
        })->get();

        $employeeName = trim(($employee->firstname ?? '') . ' ' . ($employee->lastname ?? ''));
        foreach ($hrUsers as $hrUser) {
            if ($hrUser->id !== Auth::id()) {
                $hrUser->notify(new PdsUpdatedNotification(
                    employee: $employee,
                    title: 'PDS Updated',
                    message: "{$employeeName} updated their {$year} Personal Data Sheet.",
                    year: $year,
                ));
            }
        }

    }

    public function archiveYear(Employee $employee, int $year, PdsSnapshotService $snapshots): RedirectResponse
    {
        abort_unless($snapshots->hasYear($employee, $year), 404);
        $snapshots->archiveYear($employee, $year);
        AuditLogListener::logActivity('Archive PDS', 'Employees', "Archived {$year} PDS for employee #{$employee->id}.", auth()->user());
        return redirect()->route('employees.show', ['employee' => $employee, 'tab' => 'pds', 'pds_year' => $year])
            ->with('success', "{$year} PDS moved to Archive.");
    }

    private function pdsReviewUpdates(Employee $employee): array
    {
        $reviews = $employee->pdsSectionReviews->where('status', 'pending')->keyBy('section_name');

        return [
            'personal' => $this->labelsForChangedFields($reviews->get('Personal Information')?->changed_fields ?? [], $this->personalFieldLabels(), null, false),
            'family' => array_merge(
                $this->labelsForChangedFields($reviews->get('Family Background')?->changed_fields ?? [], $this->familyFieldLabels(), null, false),
                $this->labelsForChangedFields($reviews->get('Family Background')?->changed_fields ?? [], $this->childFieldLabels(), 'children.')
            ),
            'education' => $this->labelsForChangedFields($reviews->get('Educational Background')?->changed_fields ?? [], $this->educationFieldLabels()),
            'eligibility' => $this->labelsForChangedFields($reviews->get('Civil Service Eligibility')?->changed_fields ?? [], $this->eligibilityFieldLabels()),
            'work' => $this->labelsForChangedFields($reviews->get('Work Experience')?->changed_fields ?? [], $this->workFieldLabels()),
            'voluntary' => $this->labelsForChangedFields($reviews->get('Voluntary Work')?->changed_fields ?? [], $this->voluntaryFieldLabels()),
            'training' => $this->labelsForChangedFields($reviews->get('Training')?->changed_fields ?? [], $this->trainingFieldLabels()),
            'otherinfo' => array_merge(
                $this->labelsForChangedFields($reviews->get('Other Information')?->changed_fields ?? [], $this->otherFieldLabels()),
                $this->labelsForChangedFields($reviews->get('References')?->changed_fields ?? [], $this->referenceFieldLabels(), 'references.')
            ),
            'declaration' => array_merge(
                $this->labelsForChangedFields($reviews->get('References')?->changed_fields ?? [], $this->questionnaireFieldLabels(), 'questionnaire.'),
                $this->labelsForChangedFields($reviews->get('References')?->changed_fields ?? [], $this->governmentIdFieldLabels(), 'gov_id.')
            ),
        ];
    }

    private function changedFieldsBySection(Employee $employee, Request $request): array
    {
        return [
            'Personal Information' => array_merge(
                $this->changedKeysFromInput($employee->pdsPersonal, $request->input('personal', []), array_keys($this->personalFieldLabels())),
                $this->pdsFileChanged($request, 'pds_photo', 'public_uploads', $employee->profile_picture) ? ['pds_photo'] : []
            ),
            'Family Background' => array_merge(
                $this->changedKeysFromInput($employee->pdsFamily, $request->input('family', []), array_keys($this->familyFieldLabels())),
                $this->changedKeysFromRows($employee->pdsChildren, $request->input('children', []), array_keys($this->childFieldLabels()), 'children')
            ),
            'Educational Background' => $this->changedKeysFromRows($employee->pdsEducation, $request->input('education', []), array_keys($this->educationFieldLabels())),
            'Civil Service Eligibility' => $this->changedKeysFromRows($employee->pdsEligibilities, $request->input('eligibility', []), array_keys($this->eligibilityFieldLabels())),
            'Work Experience' => $this->changedKeysFromRows($employee->pdsWorkExperiences, $request->input('work_experience', []), array_keys($this->workFieldLabels())),
            'Voluntary Work' => $this->changedKeysFromRows($employee->pdsVoluntaryWorks, $request->input('voluntary', []), array_keys($this->voluntaryFieldLabels())),
            'Training' => $this->changedKeysFromRows($employee->pdsTrainings, $request->input('training', []), array_keys($this->trainingFieldLabels())),
            'Other Information' => $this->changedKeysFromRows($employee->pdsOthers, $request->input('others', []), array_keys($this->otherFieldLabels())),
            'References' => array_merge(
                $this->changedKeysFromRows($employee->pdsReferences, $request->input('references', []), array_keys($this->referenceFieldLabels()), 'references'),
                $this->changedKeysFromInput($employee->pdsQuestionnaire, $request->input('questionnaire', []), array_keys($this->questionnaireFieldLabels()), 'questionnaire'),
                $this->changedKeysFromInput($employee->pdsGovId, $request->input('gov_id', []), array_keys($this->governmentIdFieldLabels()), 'gov_id'),
                $this->pdsFileChanged($request, 'pds_signature', 'signatures', $employee->pdsGovId?->signature_path ?? $employee->e_signature_path) ? ['gov_id.signature_path'] : []
            ),
        ];
    }

    private function pdsFileChanged(Request $request, string $field, string $disk, ?string $path): bool
    {
        if (!$request->hasFile($field)) return false;
        $storage = \Illuminate\Support\Facades\Storage::disk($disk);
        return !$path || !$storage->exists($path) || hash_file('sha256', $request->file($field)->getRealPath()) !== hash('sha256', $storage->get($path));
    }

    private function changedKeysFromInput($record, array $input, array $fields, ?string $prefix = null): array
    {
        $changed = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            if ($this->normalizePdsValue($record?->{$field} ?? null, $field) !== $this->normalizePdsValue($input[$field] ?? null, $field)) {
                $changed[] = $prefix ? "{$prefix}.{$field}" : $field;
            }
        }

        return $changed;
    }

    private function changedKeysFromRows($rows, array $inputRows, array $fields, ?string $prefix = null): array
    {
        $changed = [];
        $existingRows = $rows->values();
        $inputRows = array_values($inputRows);
        $maxRows = max($existingRows->count(), count($inputRows));

        for ($index = 0; $index < $maxRows; $index++) {
            $record = $existingRows->get($index);
            $input = $inputRows[$index] ?? [];

            foreach ($fields as $field) {
                $oldValue = $record?->{$field} ?? null;
                $newValue = $field === 'attachment_path' ? ($input['existing_attachment_path'] ?? $input[$field] ?? null) : ($input[$field] ?? null);

                if ($field === 'attachment_path' && !\App\Services\PdsSubmissionService::filesDiffer('documents', $oldValue, $newValue)) continue;
                if ($this->normalizePdsValue($oldValue, $field) !== $this->normalizePdsValue($newValue, $field)) {
                    $changed[] = $prefix ? "{$prefix}.{$index}.{$field}" : "{$index}.{$field}";
                }
            }
        }

        return $changed;
    }

    private function normalizePdsValue($value, ?string $field = null): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) ($value ?? ''));
        if (in_array(strtoupper($value), ['NA', 'N/A'], true)) return '';
        if (in_array($field, ['umid_no','pagibig_id_no','philhealth_no','sss_no','tin_no','philsys_no','mobile_no','telephone_no'], true) && preg_match('/^[+\d\s().-]+$/', $value)) return preg_replace('/[^+\d]/', '', $value);
        if (in_array($field, ['monthly_salary','number_of_hours','rating','height_m','weight_kg','salary_schedule_year','is_gov_service'], true) && preg_match('/^\d+(?:,\d{3})*(?:\.\d+)?$/', $value)) {
            $number = str_replace(',', '', $value);
            // Preserve identifiers and leading zeros.
            if (!str_starts_with($number, '0') || str_starts_with($number, '0.')) return rtrim(rtrim(number_format((float)$number, 6, '.', ''), '0'), '.');
        }
        return $value;
    }

    private function markPdsSectionChanged(Employee $employee, string $sectionName, array $changedFields): void
    {
        $changedFields = array_values(array_unique(array_filter($changedFields)));

        $review = $employee->pdsSectionReviews()->firstOrNew(['section_name' => $sectionName]);
        if (empty($changedFields)) {
            if ($review->exists && in_array($review->status, ['pending', 'rejected'], true)) {
                $review->update(['status' => 'approved', 'changed_fields' => [], 'remarks' => null, 'reviewed_by_id' => null]);
            }
            return;
        }

        $review->status = 'pending';
        $review->changed_fields = array_values(array_unique($changedFields));
        $review->reviewed_by_id = null;
        $review->remarks = null;
        $review->save();
    }

    private function labelsForChangedFields(array $changedFields, array $fieldLabels, ?string $prefix = null, bool $includeDottedFields = true): array
    {
        return collect($changedFields)
            ->filter(function ($field) use ($prefix, $includeDottedFields) {
                if (str_starts_with($field, '_')) return false;
                if ($prefix) {
                    return str_starts_with($field, $prefix);
                }

                return $includeDottedFields || ! str_contains($field, '.');
            })
            ->map(function ($field) use ($fieldLabels, $prefix) {
                $field = $prefix ? substr($field, strlen($prefix)) : $field;
                $baseField = str_contains($field, '.') ? substr($field, strrpos($field, '.') + 1) : $field;

                return $fieldLabels[$baseField] ?? $this->humanizeChangedField($baseField);
            })
            ->unique()
            ->values()
            ->all();
    }

    private function pdsReviewChangedInputNames(Employee $employee): array
    {
        $reviews = $employee->pdsSectionReviews->keyBy('section_name');
        $inputNames = [];

        foreach ($reviews->get('Personal Information')?->changed_fields ?? [] as $field) {
            if ($field === 'pds_photo') {
                $inputNames[] = 'pds_photo';
                continue;
            }

            $inputNames[] = "personal[{$field}]";
        }

        foreach ($reviews->get('Family Background')?->changed_fields ?? [] as $field) {
            if (str_starts_with($field, 'children.')) {
                $inputNames[] = $this->inputNameFromDottedField($field, 'children');
                continue;
            }

            $inputNames[] = "family[{$field}]";
        }

        $rowSectionMap = [
            'Educational Background' => 'education',
            'Civil Service Eligibility' => 'eligibility',
            'Work Experience' => 'work_experience',
            'Voluntary Work' => 'voluntary',
            'Training' => 'training',
            'Other Information' => 'others',
        ];

        foreach ($rowSectionMap as $sectionName => $inputPrefix) {
            foreach ($reviews->get($sectionName)?->changed_fields ?? [] as $field) {
                $inputNames[] = $this->inputNameFromDottedField($field, $inputPrefix);
            }
        }

        foreach ($reviews->get('References')?->changed_fields ?? [] as $field) {
            if (str_starts_with($field, 'references.')) {
                $inputNames[] = $this->inputNameFromDottedField($field, 'references');
            } elseif (str_starts_with($field, 'questionnaire.')) {
                $inputNames[] = 'questionnaire['.substr($field, strlen('questionnaire.')).']';
            } elseif (str_starts_with($field, 'gov_id.')) {
                $inputNames[] = 'gov_id['.substr($field, strlen('gov_id.')).']';
            }
        }

        return array_values(array_unique(array_filter($inputNames)));
    }

    private function inputNameFromDottedField(string $field, string $inputPrefix): ?string
    {
        $field = str_starts_with($field, "{$inputPrefix}.") ? substr($field, strlen($inputPrefix) + 1) : $field;
        $parts = explode('.', $field);

        if (count($parts) < 2) {
            return null;
        }

        return "{$inputPrefix}[{$parts[0]}][{$parts[1]}]";
    }

    private function humanizeChangedField(string $field): string
    {
        return str($field)->replace('_', ' ')->title()->toString();
    }

    private function personalFieldLabels(): array
    {
        return [
            'surname' => 'Surname',
            'firstname' => 'First name',
            'middlename' => 'Middle name',
            'name_extension' => 'Name extension',
            'date_of_birth' => 'Date of birth',
            'place_of_birth' => 'Place of birth',
            'sex' => 'Sex',
            'civil_status' => 'Civil status',
            'height_m' => 'Height',
            'weight_kg' => 'Weight',
            'blood_type' => 'Blood type',
            'gsis_id_no' => 'GSIS ID no.',
            'pagibig_id_no' => 'Pag-IBIG ID no.',
            'philhealth_no' => 'PhilHealth no.',
            'sss_no' => 'SSS no.',
            'tin_no' => 'TIN no.',
            'agency_employee_no' => 'Agency employee no.',
            'umid_no' => 'UMID ID no.',
            'philsys_no' => 'PhilSys no.',
            'citizenship' => 'Citizenship',
            'citizenship_type' => 'Citizenship type',
            'citizenship_country' => 'Citizenship country',
            'res_house_no' => 'Residential house/block/lot no.',
            'res_street' => 'Residential street',
            'res_subdivision' => 'Residential subdivision/village',
            'res_region' => 'Residential region',
            'res_province' => 'Residential province',
            'res_city' => 'Residential city/municipality',
            'res_barangay' => 'Residential barangay',
            'res_zip_code' => 'Residential ZIP code',
            'perm_house_no' => 'Permanent house/block/lot no.',
            'perm_street' => 'Permanent street',
            'perm_subdivision' => 'Permanent subdivision/village',
            'perm_region' => 'Permanent region',
            'perm_province' => 'Permanent province',
            'perm_city' => 'Permanent city/municipality',
            'perm_barangay' => 'Permanent barangay',
            'perm_zip_code' => 'Permanent ZIP code',
            'telephone_no' => 'Telephone no.',
            'mobile_no' => 'Mobile no.',
            'email_address' => 'Email address',
            'pds_photo' => 'Official photo',
        ];
    }

    private function familyFieldLabels(): array
    {
        return [
            'spouse_surname' => 'Spouse surname',
            'spouse_firstname' => 'Spouse first name',
            'spouse_middlename' => 'Spouse middle name',
            'spouse_extension' => 'Spouse extension',
            'spouse_occupation' => 'Spouse occupation',
            'spouse_employer' => 'Spouse employer',
            'spouse_business_address' => 'Spouse business address',
            'spouse_telephone_no' => 'Spouse telephone no.',
            'father_surname' => 'Father surname',
            'father_firstname' => 'Father first name',
            'father_middlename' => 'Father middle name',
            'father_extension' => 'Father extension',
            'mother_maiden_surname' => 'Mother maiden surname',
            'mother_firstname' => 'Mother first name',
            'mother_middlename' => 'Mother middle name',
        ];
    }

    private function childFieldLabels(): array
    {
        return ['fullname' => 'Child name', 'date_of_birth' => 'Child date of birth'];
    }

    private function educationFieldLabels(): array
    {
        return ['level' => 'Education level', 'school_name' => 'School name', 'course' => 'Course', 'period_from' => 'Education period from', 'period_to' => 'Education period to', 'highest_level' => 'Highest level', 'year_graduated' => 'Year graduated', 'honors' => 'Honors'];
    }

    private function eligibilityFieldLabels(): array
    {
        return ['title' => 'Eligibility title', 'rating' => 'Rating', 'date_of_exam' => 'Date of examination', 'place_of_exam' => 'Place of examination', 'license_number' => 'License number', 'license_validity' => 'License validity'];
    }

    private function workFieldLabels(): array
    {
        return ['date_from' => 'Work date from', 'date_to' => 'Work date to', 'position_title' => 'Position title', 'company' => 'Department/agency/company', 'monthly_salary' => 'Monthly salary', 'salary_grade' => 'Salary grade', 'salary_step' => 'Salary step', 'salary_schedule_year' => 'Salary schedule year', 'appointment_status' => 'Appointment status', 'is_gov_service' => 'Government service'];
    }

    private function voluntaryFieldLabels(): array
    {
        return ['organization_name' => 'Organization name', 'date_from' => 'Voluntary work date from', 'date_to' => 'Voluntary work date to', 'number_of_hours' => 'Number of hours', 'position' => 'Position/nature of work'];
    }

    private function trainingFieldLabels(): array
    {
        return ['title' => 'Training title', 'date_from' => 'Training date from', 'date_to' => 'Training date to', 'number_of_hours' => 'Number of hours', 'type' => 'Training type', 'conducted_by' => 'Conducted/sponsored by', 'attachment_path' => 'Training attachment'];
    }

    private function otherFieldLabels(): array
    {
        return ['type' => 'Other information type', 'description' => 'Other information details'];
    }

    private function referenceFieldLabels(): array
    {
        return ['name' => 'Reference name', 'address' => 'Reference address', 'telephone_no' => 'Reference telephone no.'];
    }

    private function questionnaireFieldLabels(): array
    {
        return ['q34_a' => 'Question 34-A', 'q34_b' => 'Question 34-B', 'q34_details' => 'Question 34 details', 'q35_a' => 'Question 35-A', 'q35_b' => 'Question 35-B', 'q35_details' => 'Question 35 details', 'q35_date_filed' => 'Question 35 date filed', 'q35_status' => 'Question 35 status', 'q36' => 'Question 36', 'q36_details' => 'Question 36 details', 'q37' => 'Question 37', 'q37_details' => 'Question 37 details', 'q38_a' => 'Question 38-A', 'q38_a_details' => 'Question 38-A details', 'q38_b' => 'Question 38-B', 'q38_b_details' => 'Question 38-B details', 'q39' => 'Question 39', 'q39_details' => 'Question 39 details', 'q40_a' => 'Question 40-A', 'q40_a_details' => 'Question 40-A details', 'q40_b' => 'Question 40-B', 'q40_b_details' => 'Question 40-B details', 'q40_c' => 'Question 40-C', 'q40_c_details' => 'Question 40-C details'];
    }

    private function governmentIdFieldLabels(): array
    {
        return ['id_type' => 'Government ID type', 'id_no' => 'Government ID number', 'date_place_issuance' => 'ID date/place of issuance', 'signature_path' => 'Signature'];
    }

    private function cityZipCodes(): array
    {
        return [
            'Davao De Oro|Compostela' => '8803',
            'Davao De Oro|Laak' => '8810',
            'Davao De Oro|Mabini' => '8115',
            'Davao De Oro|Maco' => '8114',
            'Davao De Oro|Maragusan' => '8808',
            'Davao De Oro|Mawab' => '8108',
            'Davao De Oro|Monkayo' => '8111',
            'Davao De Oro|Montevista' => '8107',
            'Davao De Oro|Nabunturan' => '8800',
            'Davao De Oro|New Bataan' => '8110',
            'Davao De Oro|Pantukan' => '8117',
            'Davao Del Norte|Asuncion' => '8102',
            'Davao Del Norte|Braulio E. Dujali' => '8106',
            'Davao Del Norte|Carmen' => '8101',
            'Davao Del Norte|City of Panabo' => '8105',
            'Davao Del Norte|City of Tagum' => '8100',
            'Davao Del Norte|Island Garden City of Samal' => '8119',
            'Davao Del Norte|Kapalong' => '8113',
            'Davao Del Norte|New Corella' => '8104',
            'Davao Del Norte|San Isidro' => '8100',
            'Davao Del Norte|Santo Tomas' => '8112',
            'Davao Del Norte|Sawata' => '8102',
            'Davao Del Norte|Talaingod' => '8100',
            'Davao Del Sur|Bansalan' => '8005',
            'Davao Del Sur|City of Davao' => '8000',
            'Independent City - Region XI (Davao Region)|City of Davao' => '8000',
            'Davao Del Sur|City of Digos' => '8002',
            'Davao Del Sur|Hagonoy' => '8006',
            'Davao Del Sur|Kiblawan' => '8008',
            'Davao Del Sur|Magsaysay' => '8004',
            'Davao Del Sur|Malalag' => '8010',
            'Davao Del Sur|Matanao' => '8003',
            'Davao Del Sur|Padada' => '8007',
            'Davao Del Sur|Santa Cruz' => '8001',
            'Davao Del Sur|Sulop' => '8009',
            'Davao Occidental|Don Marcelino' => '8013',
            'Davao Occidental|Jose Abad Santos' => '8014',
            'Davao Occidental|Malita' => '8012',
            'Davao Occidental|Santa Maria' => '8011',
            'Davao Occidental|Sarangani' => '8015',
            'Davao Oriental|Baganga' => '8204',
            'Davao Oriental|Banaybanay' => '8208',
            'Davao Oriental|Boston' => '8206',
            'Davao Oriental|Caraga' => '8203',
            'Davao Oriental|Cateel' => '8205',
            'Davao Oriental|City of Mati' => '8200',
            'Davao Oriental|Governor Generoso' => '8210',
            'Davao Oriental|Lupon' => '8207',
            'Davao Oriental|Manay' => '8202',
            'Davao Oriental|San Isidro' => '8209',
            'Davao Oriental|Tarragona' => '8201',
            'Independent City - National Capital Region (NCR)|City of Manila' => '1000',
            'Independent City - National Capital Region (NCR)|Quezon City' => '1100',
            'Independent City - National Capital Region (NCR)|City of Caloocan' => '1400',
            'Independent City - National Capital Region (NCR)|City of Makati' => '1200',
            'Independent City - National Capital Region (NCR)|City of Pasig' => '1600',
            'Independent City - National Capital Region (NCR)|City of Taguig' => '1630',
            'Independent City - National Capital Region (NCR)|City of Parañaque' => '1700',
            'Independent City - National Capital Region (NCR)|City of Las Piñas' => '1740',
            'Independent City - National Capital Region (NCR)|City of Mandaluyong' => '1550',
            'Independent City - National Capital Region (NCR)|City of Marikina' => '1800',
            'Independent City - National Capital Region (NCR)|City of Muntinlupa' => '1770',
            'Independent City - National Capital Region (NCR)|City of Valenzuela' => '1440',
            'Independent City - National Capital Region (NCR)|City of Malabon' => '1470',
            'Independent City - National Capital Region (NCR)|City of Navotas' => '1485',
            'Independent City - National Capital Region (NCR)|City of San Juan' => '1500',
            'Independent City - National Capital Region (NCR)|Pasay City' => '1300',
            'Independent City - National Capital Region (NCR)|Pateros' => '1620',
            'Independent City - Region VII (Central Visayas)|City of Cebu' => '6000',
            'Independent City - Region X (Northern Mindanao)|City of Cagayan de Oro' => '9000',
            'Independent City - Region XII (SOCCSKSARGEN)|City of General Santos' => '9500',
            'Independent City - Region IX (Zamboanga Peninsula)|City of Zamboanga' => '7000',
            'Independent City - Region VI (Western Visayas)|City of Iloilo' => '5000',
            'Independent City - Negros Island Region (NIR)|City of Bacolod' => '6100',
            'Independent City - Cordillera Administrative Region (CAR)|City of Baguio' => '2600',
        ];
    }
}
