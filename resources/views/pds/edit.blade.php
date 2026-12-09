<x-app-layout>
    <x-slot name="title">{{ __('Update Personal Data Sheet (CS Form No. 212)') }}</x-slot>

    @php
        $isReadOnly = $isReadOnly ?? false;
        $pdsReviewChangedInputNames = $pdsReviewChangedInputNames ?? [];
        $selectedYear = $selectedYear ?? (int) now()->year;
        $pdsYears = $pdsYears ?? collect([(int) now()->year]);
        $pdsCompletion = app(\App\Services\PdsCompletionService::class)->summary($employee->pdsSectionReviews);
        $pdsApproved = app(\App\Services\PdsSnapshotService::class)->employeeForYear($employee, $selectedYear);
        $pdsRelations = ['personal'=>'pdsPersonal','family'=>'pdsFamily','children'=>'pdsChildren','education'=>'pdsEducation','eligibility'=>'pdsEligibilities','work_experience'=>'pdsWorkExperiences','voluntary'=>'pdsVoluntaryWorks','training'=>'pdsTrainings','others'=>'pdsOthers','references'=>'pdsReferences','questionnaire'=>'pdsQuestionnaire','gov_id'=>'pdsGovId'];
        $pdsApprovedValues = [];
        foreach ($pdsRelations as $prefix=>$relation) {
            $fields = \App\Services\PdsSubmissionService::FIELDS[$prefix] ?? array_merge(\App\Services\PdsSubmissionService::QUESTIONS, ['q34_details','q35_details','q35_date_filed','q35_status','q36_details','q37_details','q38_a_details','q38_b_details','q39_details','q40_a_details','q40_b_details','q40_c_details']);
            $records = in_array($prefix, ['personal','family','questionnaire','gov_id'], true) ? [null=>$pdsApproved->{$relation}] : $pdsApproved->{$relation};
            foreach ($records as $index=>$record) foreach ($fields as $field) {
                $value = $record?->{$field};
                if ($value instanceof \DateTimeInterface) $value = $value->format('Y-m-d');
                $key = in_array($prefix, ['personal','family','questionnaire','gov_id'], true) ? "$prefix.$field" : "$prefix.$index.$field";
                $pdsApprovedValues[$key] = $value;
            }
        }
        $pdsSectionTabs = ['Personal Information'=>'personal','Family Background'=>'family','Educational Background'=>'education','Civil Service Eligibility'=>'eligibility','Work Experience'=>'work','Voluntary Work'=>'voluntary','Training'=>'training','Other Information'=>'otherinfo','References'=>'declaration'];
        $pdsChangedTabs = [];
        foreach ($employee->pdsSectionReviews as $review) {
            if (!in_array($review->status, ['pending','rejected'], true) || empty($review->changed_fields)) continue;
            $reviewFields = array_values(array_filter($review->changed_fields, fn ($field) => !str_starts_with($field, '_')));
            if (!$reviewFields) continue;
            if ($review->section_name === 'References') {
                foreach ($reviewFields as $field) $pdsChangedTabs[str_starts_with($field, 'references.') ? 'otherinfo' : 'declaration'] = true;
            } elseif (isset($pdsSectionTabs[$review->section_name])) $pdsChangedTabs[$pdsSectionTabs[$review->section_name]] = true;
        }
        $pdsTrainingFilesChanged = collect(range(0, max($employee->pdsTrainings->count(), $pdsApproved->pdsTrainings->count())))->contains(fn ($index) => \App\Services\PdsSubmissionService::filesDiffer('documents', $pdsApproved->pdsTrainings->values()->get($index)?->attachment_path, $employee->pdsTrainings->values()->get($index)?->attachment_path));
        $pdsEditorConfig = ['schema'=>\App\Services\PdsSubmissionService::FIELDS, 'essential'=>\App\Services\PdsSubmissionService::ESSENTIAL, 'optionalLists'=>\App\Services\PdsSubmissionService::OPTIONAL_LISTS, 'approved'=>$pdsApprovedValues, 'approvedNa'=>$pdsApproved->pds_na_fields ?? [], 'na'=>old('pds_na', $employee->pds_na_fields ?? []), 'errors'=>$errors->keys(), 'pendingFields'=>$pdsReviewChangedInputNames, 'uploadTabs'=>array_values(array_filter([\App\Services\PdsSubmissionService::filesDiffer('public_uploads', $pdsApproved->profile_picture, $employee->profile_picture) ? 'declaration' : null, \App\Services\PdsSubmissionService::filesDiffer('signatures', $pdsApproved->pdsGovId?->signature_path ?? $pdsApproved->e_signature_path, $employee->pdsGovId?->signature_path ?? $employee->e_signature_path) ? 'declaration' : null, $pdsTrainingFilesChanged ? 'training' : null]))];

    @endphp

    <script id="pds-editor-config" type="application/json">{!! json_encode($pdsEditorConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <style>
        .pds-form-body fieldset:disabled input:not([type="hidden"]),
        .pds-form-body fieldset:disabled select,
        .pds-form-body fieldset:disabled textarea,
        .pds-form-body [data-pds-na-disabled] {
            background-color: #f2f4ff !important;
            color: #94a3b8 !important;
            border-color: #cbd5e1 !important;
            border-bottom-style: dashed !important;
            cursor: not-allowed !important;
            opacity: 1 !important;
            -webkit-text-fill-color: #94a3b8 !important;
        }
        .pds-form-body fieldset:disabled input[type="radio"], .pds-form-body fieldset:disabled input[type="checkbox"] { opacity: .45 !important; accent-color: #94a3b8 !important; }
        .pds-na-choice { display: inline-flex; align-items: center; gap: 3px; font-size: 9px; line-height: 1.4; color: #64748b; white-space: nowrap; }
        .pds-na-choice input { width: 11px; height: 11px; padding: 0 !important; }

        /* Always-visible field background only */
        .pds-form-body input:not([type="radio"]):not([type="checkbox"]):not([type="hidden"]):not([type="file"]),
        .pds-form-body select,
        .pds-form-body textarea {
            background-color: #eef2ff !important;
            padding-left: 0.375rem !important;
            padding-right: 0.375rem !important;
        }

        /* Radio button styling for high contrast and clear visibility */
        .pds-line-page input[type="radio"] {
            appearance: auto !important;
            -webkit-appearance: auto !important;
            accent-color: #3730a3 !important;
            width: 17px !important;
            height: 17px !important;
            cursor: pointer;
            margin: 0 !important;
            vertical-align: middle;
        }
        .pds-line-page input[type="radio"]:checked {
            accent-color: #3730a3 !important;
        }

        @if($isReadOnly)
        .pds-line-page .pds-form-body input:not([type="radio"]):not([type="checkbox"]):not([type="file"]),
        .pds-line-page .pds-form-body select,
        .pds-line-page .pds-form-body textarea {
            pointer-events: none !important;
            user-select: text !important;
            background-color: #f8fafc !important;
            border-bottom-style: solid !important;
            border-bottom-color: #cbd5e1 !important;
            color: #1e293b !important;
            cursor: default !important;
        }
        .pds-line-page .pds-form-body input[type="radio"],
        .pds-line-page .pds-form-body input[type="checkbox"],
        .pds-line-page .pds-form-body label {
            pointer-events: none !important;
            cursor: default !important;
            accent-color: #3730a3 !important;
        }
        .pds-line-page .pds-form-body input[type="radio"],
        .pds-line-page .pds-form-body input[type="checkbox"] {
            opacity: 0.65 !important;
        }
        .pds-line-page .pds-form-body label:has(input[type="radio"]),
        .pds-line-page .pds-form-body label:has(input[type="radio"]) span,
        .pds-line-page .pds-form-body label:has(input[type="checkbox"]),
        .pds-line-page .pds-form-body label:has(input[type="checkbox"]) span {
            color: #94a3b8 !important;
            opacity: 0.85 !important;
        }
        .pds-line-page .pds-form-body button,
        .pds-line-page .pds-form-body input[type="file"] {
            display: none !important;
        }
        @endif
    </style>

    @php
        $allowedTabs = ['personal', 'family', 'education', 'eligibility', 'work', 'voluntary', 'training', 'otherinfo', 'declaration'];
        $initialTab = in_array(request('tab'), $allowedTabs, true) ? request('tab') : 'personal';
    @endphp

    @php
        $yearOptions = range(now()->year, 1950);
        $salaryScheduleYears = collect(range((int) now()->year, 2000))
            ->merge(\App\Models\SalaryRate::where('is_active', true)->pluck('year'))
            ->merge($employee->pdsWorkExperiences->pluck('salary_schedule_year'))
            ->filter()->map(fn ($year) => (int) $year)->unique()->sortDesc()->values();
    @endphp

    <div class="pds-line-page min-h-screen bg-slate-50 px-2 py-3" x-data="{
        init() {
            if (!Array.isArray(this.references)) this.references = [];
            while (this.references.length < 3) {
                this.references.push({ name: '', address: '', telephone_no: '' });
            }
            this.normalizeMobileNumber();
            this.normalizePagibigIdNo();
            this.normalizePhilhealthNo();
            this.normalizeUmidNo();
            this.normalizeSssNo();
            this.normalizePhilsysNo();
            this.normalizeTinNo();
            this.$nextTick(() => window.pdsEditor?.mount(this.$el, this));
        },
        tab: @js($initialTab),
        historyModalOpen: false,
        editing: {{ !$isReadOnly && $errors->any() ? 'true' : 'false' }},
        salaryRates: @js(\App\Models\SalaryRate::where('is_active', true)->get(['year', 'salary_grade', 'salary_step', 'monthly_salary'])),
        salaryRateFor(w) { return this.salaryRates.find(r => String(r.year) === String(w.salary_schedule_year) && r.salary_grade === w.salary_grade && r.salary_step === w.salary_step); },
        applySalaryRate(w) { const rate = this.salaryRateFor(w); if (rate) w.monthly_salary = rate.monthly_salary; },
        children: @js(old('children', $employee->pdsChildren->count() > 0 ? $employee->pdsChildren->map(fn ($child) => array_merge($child->toArray(), ['date_of_birth' => $child->date_of_birth?->format('Y-m-d') ?? '']))->all() : [['fullname' => '', 'date_of_birth' => '']])),
        education: @if(old('education') !== null) @js(old('education')) @else {{ $employee->pdsEducation->count() > 0 ? $employee->pdsEducation->toJson() : '[{level: \'\', school_name: \'\', course: \'\', period_from: \'\', period_to: \'\', highest_level: \'\', year_graduated: \'\', honors: \'\'}]' }} @endif,
        eligibility: @if(old('eligibility') !== null) @js(old('eligibility')) @else {{ $employee->pdsEligibilities->count() > 0 ? $employee->pdsEligibilities->toJson() : '[{title: \'\', rating: \'\', date_of_exam: \'\', place_of_exam: \'\', license_number: \'\', license_validity: \'\'}]' }} @endif,
        work: @if(old('work_experience') !== null) @js(old('work_experience')) @else {{ $employee->pdsWorkExperiences->count() > 0 ? $employee->pdsWorkExperiences->toJson() : '[{date_from: \'\', date_to: \'\', position_title: \'\', company: \'\', monthly_salary: \'\', salary_grade: \'\', appointment_status: \'\', is_gov_service: 0}]' }} @endif,
        training: @if(old('training') !== null) @js(old('training')) @else {{ $employee->pdsTrainings->count() > 0 ? $employee->pdsTrainings->toJson() : '[{title: \'\', date_from: \'\', date_to: \'\', number_of_hours: \'\', attachment_path: \'\', type: \'\', conducted_by: \'\'}]' }} @endif,
        voluntary: @if(old('voluntary') !== null) @js(old('voluntary')) @else {{ $employee->pdsVoluntaryWorks->count() > 0 ? $employee->pdsVoluntaryWorks->toJson() : '[{organization_name: \'\', date_from: \'\', date_to: \'\', number_of_hours: \'\', position: \'\'}]' }} @endif,
        others: @if(old('others') !== null) @js(old('others')) @else {{ $employee->pdsOthers->count() > 0 ? $employee->pdsOthers->toJson() : '[{type: \'Skill\', description: \'\'}]' }} @endif,
        references: @if(old('references') !== null) @js(old('references')) @else {{ $employee->pdsReferences->count() > 0 ? $employee->pdsReferences->toJson() : '[{name: \'\', address: \'\', telephone_no: \'\'}, {name: \'\', address: \'\', telephone_no: \'\'}, {name: \'\', address: \'\', telephone_no: \'\'}]' }} @endif,
        rowKey(row) {
            if (!row._formRowKey) Object.defineProperty(row, '_formRowKey', { value: 'row-' + Date.now() + '-' + Math.random().toString(36).slice(2), enumerable: false });
            return row._formRowKey;
        },
        addresses: {
            res_region: @js(old('personal.res_region', $employee->pdsPersonal?->res_region)),
            res_province: @js(old('personal.res_province', $employee->pdsPersonal?->res_province)),
            res_city: @js(old('personal.res_city', $employee->pdsPersonal?->res_city)),
            res_barangay: @js(old('personal.res_barangay', $employee->pdsPersonal?->res_barangay)),
            res_zip_code: @js(old('personal.res_zip_code', $employee->pdsPersonal?->res_zip_code)),
            perm_region: @js(old('personal.perm_region', $employee->pdsPersonal?->perm_region)),
            perm_province: @js(old('personal.perm_province', $employee->pdsPersonal?->perm_province)),
            perm_city: @js(old('personal.perm_city', $employee->pdsPersonal?->perm_city)),
            perm_barangay: @js(old('personal.perm_barangay', $employee->pdsPersonal?->perm_barangay)),
            perm_zip_code: @js(old('personal.perm_zip_code', $employee->pdsPersonal?->perm_zip_code))
        },
        mobile_no: @js(old('personal.mobile_no', $employee->pdsPersonal?->mobile_no)),
        umid_no: @js(old('personal.umid_no', \App\Support\PdsFormatter::umidNo($employee->pdsPersonal?->umid_no, ''))),
        pagibig_id_no: @js(old('personal.pagibig_id_no', \App\Support\PdsFormatter::pagibigIdNo($employee->pdsPersonal?->pagibig_id_no, ''))),
        philhealth_no: @js(old('personal.philhealth_no', \App\Support\PdsFormatter::philhealthNo($employee->pdsPersonal?->philhealth_no, ''))),
        sss_no: @js(old('personal.sss_no', \App\Support\PdsFormatter::sssNo($employee->pdsPersonal?->sss_no, ''))),
        philsys_no: @js(old('personal.philsys_no', \App\Support\PdsFormatter::philsysNo($employee->pdsPersonal?->philsys_no, ''))),
        tin_no: @js(old('personal.tin_no', \App\Support\PdsFormatter::tinNo($employee->pdsPersonal?->tin_no, ''))),
        locationOptions: {
            regions: @js($locationOptionSets['ph_regions']),
            provinces: @js($locationOptionSets['ph_provinces']),
            cities: @js($locationOptionSets['ph_cities']),
            barangays: @js($locationOptionSets['ph_barangays'])
        },
        cityZipCodes: @js($cityZipCodes),
        optionsFor(options, parentValue, currentValue = '') {
            if (!parentValue) {
                return currentValue ? [{ label: currentValue, value: currentValue }] : [];
            }

            const linkedOptions = options.filter((option) => String(option.parent_value || '') === String(parentValue));

            if (linkedOptions.length) {
                if (currentValue && !linkedOptions.some((o) => String(o.value) === String(currentValue))) {
                    return [{ label: currentValue, value: currentValue }, ...linkedOptions];
                }
                return linkedOptions;
            }

            return options.filter((option) => !option.parent_value);
        },
        provinceOptions(prefix) {
            return this.optionsFor(this.locationOptions.provinces, this.addresses[`${prefix}_region`], this.addresses[`${prefix}_province`]);
        },
        cityOptions(prefix) {
            return this.optionsFor(this.locationOptions.cities, this.addresses[`${prefix}_province`], this.addresses[`${prefix}_city`]);
        },
        barangayOptions(prefix) {
            return this.optionsFor(this.locationOptions.barangays, this.addresses[`${prefix}_city`], this.addresses[`${prefix}_barangay`]);
        },
        resetAddress(prefix, level) {
            if (level === 'region') {
                this.addresses[`${prefix}_province`] = '';
                this.addresses[`${prefix}_city`] = '';
                this.addresses[`${prefix}_barangay`] = '';
                this.addresses[`${prefix}_zip_code`] = '';
            }

            if (level === 'province') {
                this.addresses[`${prefix}_city`] = '';
                this.addresses[`${prefix}_barangay`] = '';
                this.addresses[`${prefix}_zip_code`] = '';
            }

            if (level === 'city') {
                this.addresses[`${prefix}_barangay`] = '';
                this.fillZipCode(prefix);
            }
        },
        fillZipCode(prefix) {
            const province = this.addresses[`${prefix}_province`] || '';
            const city = this.addresses[`${prefix}_city`] || '';
            const selectedKey = this.normalizeLocationKey(`${province}|${city}`);
            let zipMatch = Object.entries(this.cityZipCodes)
                .find(([key]) => this.normalizeLocationKey(key) === selectedKey);

            if (!zipMatch && city) {
                const normalizedCity = this.normalizeLocationKey(city);
                zipMatch = Object.entries(this.cityZipCodes)
                    .find(([key]) => this.normalizeLocationKey(key.split('|')[1] || '') === normalizedCity);
            }

            const zip = zipMatch ? zipMatch[1] : '';

            this.addresses[`${prefix}_zip_code`] = zip;
        },
        normalizeLocationKey(value) {
            return String(value || '').toLowerCase().replace(/\s+/g, ' ').trim();
        },
        copyResidentialAddress() {
            ['house_no', 'street', 'subdivision'].forEach((key) => {
                const source = document.querySelector(`[name=&quot;personal[res_${key}]&quot;]`);
                const target = document.querySelector(`[name=&quot;personal[perm_${key}]&quot;]`);

                if (source && target) target.value = source.value;
            });

            ['region', 'province', 'city', 'barangay', 'zip_code'].forEach((key) => {
                this.addresses[`perm_${key}`] = this.addresses[`res_${key}`] || '';
            });
        },
        formatMobileNumber(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 11);
            const first = digits.slice(0, 4);
            const second = digits.slice(4, 7);
            const third = digits.slice(7, 11);

            return [first, second, third].filter(Boolean).join('-');
        },
        normalizeMobileNumber() {
            this.mobile_no = this.formatMobileNumber(this.mobile_no);
        },
        formatUmidNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 12);
            const first = digits.slice(0, 4);
            const second = digits.slice(4, 11);
            const third = digits.slice(11, 12);

            return [first, second, third].filter(Boolean).join('-');
        },
        normalizeUmidNo() {
            this.umid_no = this.formatUmidNo(this.umid_no);
        },
        formatPagibigIdNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 12);
            const first = digits.slice(0, 4);
            const second = digits.slice(4, 8);
            const third = digits.slice(8, 12);

            return [first, second, third].filter(Boolean).join('-');
        },
        normalizePagibigIdNo() {
            this.pagibig_id_no = this.formatPagibigIdNo(this.pagibig_id_no);
        },
        formatPhilhealthNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 12);
            const first = digits.slice(0, 2);
            const second = digits.slice(2, 11);
            const third = digits.slice(11, 12);

            return [first, second, third].filter(Boolean).join('-');
        },
        normalizePhilhealthNo() {
            this.philhealth_no = this.formatPhilhealthNo(this.philhealth_no);
        },
        formatSssNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 10);
            const first = digits.slice(0, 2);
            const second = digits.slice(2, 9);
            const third = digits.slice(9, 10);

            return [first, second, third].filter(Boolean).join('-');
        },
        normalizeSssNo() {
            this.sss_no = this.formatSssNo(this.sss_no);
        },
        formatPhilsysNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 16);
            const first = digits.slice(0, 4);
            const second = digits.slice(4, 8);
            const third = digits.slice(8, 12);
            const fourth = digits.slice(12, 16);

            return [first, second, third, fourth].filter(Boolean).join('-');
        },
        normalizePhilsysNo() {
            this.philsys_no = this.formatPhilsysNo(this.philsys_no);
        },
        formatTinNo(value) {
            const digits = String(value || '').replace(/\D/g, '').slice(0, 12);
            const first = digits.slice(0, 3);
            const second = digits.slice(3, 6);
            const third = digits.slice(6, 9);
            const fourth = digits.slice(9, 12);

            return [first, second, third, fourth].filter(Boolean).join('-');
        },
        normalizeTinNo() {
            this.tin_no = this.formatTinNo(this.tin_no);
        },
        signaturePreview: @js($employee->effective_signature_url),
        photoPreview: @js($employee->profile_picture_url)
    }">
        <div class="mx-auto w-full min-w-0">
            <div class="mb-6 flex flex-col gap-5 print:hidden">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center {{ $isReadOnly ? 'sm:justify-between' : 'sm:justify-end' }}">
                    @if($isReadOnly)
                        @php
                            $pdsBackUrl = in_array(request('documents_tab'), ['pending-pds', 'all-pds'], true)
                                ? route('hr.documents.index', ['tab' => request('documents_tab')])
                                : route('employees.show', ['employee' => $employee, 'tab' => 'pds']);
                        @endphp
                        <x-page-action href="{{ $pdsBackUrl }}" />
                    @endif
                    <div class="flex flex-wrap items-center gap-2">
                        @unless($isReadOnly)
                            <div class="flex items-center gap-2">
                                <label for="pds_record_year" class="text-sm font-semibold text-gray-700">{{ __('Year') }}</label>
                                <select id="pds_record_year" onchange="window.location.href = @js(route('pds.edit')) + '?year=' + this.value" class="h-9 w-28 rounded-lg border-gray-300 bg-white pl-3 pr-8 py-1 text-xs shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @foreach($pdsYears as $pdsYear)
                                        <option value="{{ $pdsYear }}" @selected((int) $selectedYear === (int) $pdsYear)>{{ $pdsYear }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endunless
                        @unless($isReadOnly)
                            @unless($isPdsArchived ?? false)
                            <button type="button" :disabled="editing" @click="editing = true" class="inline-flex h-9 w-32 items-center justify-center gap-2 rounded-lg border border-blue-300 bg-white px-4 text-xs font-black uppercase tracking-widest text-indigo-700 hover:bg-indigo-50 disabled:cursor-default disabled:opacity-50"><i class="fa-solid fa-pen" aria-hidden="true"></i> {{ __('Edit') }}</button>
                            @endunless
                        @endunless
                        {{--
                        <a href="{{ route('pds.download-excel') }}" data-no-transition class="inline-flex h-11 min-w-[8.5rem] items-center justify-center rounded-lg bg-white px-4 text-xs font-black uppercase tracking-widest text-emerald-700 ring-1 ring-emerald-100 hover:bg-emerald-50">Download Excel</a>
                        --}}
                        <a href="{{ route('pds.print', ['year' => $selectedYear]) }}" data-no-transition target="_blank" rel="noopener noreferrer" class="inline-flex h-9 w-32 items-center justify-center rounded-lg border border-indigo-700 bg-indigo-700 px-4 text-xs font-black uppercase tracking-widest text-white hover:bg-indigo-800">Preview PDS</a>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Personal Data Sheet</h2>
                        <p class="mt-2 text-sm font-medium text-slate-600">Complete your PDS, put N/A if not applicable.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs sm:justify-end">
                        @if($pdsCompletion['status'] === 'approved')<span class="font-semibold text-emerald-700">Complete — HR Approved</span>@endif
                        <button type="button" @click="historyModalOpen = true" title="PDS Remarks History" aria-label="View PDS Remarks History" class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-700 shadow-2xs transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-800 print:hidden">
                            <i class="fa-solid fa-clock-rotate-left text-sm" aria-hidden="true"></i>
                            @if(($pdsRemarkHistory ?? collect())->isNotEmpty())
                                <span class="absolute -right-1.5 -top-1.5 inline-flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-blue-800 px-1 text-[9px] font-black text-white">{{ $pdsRemarkHistory->count() }}</span>
                            @endif
                        </button>
                    </div>
                    @if($isPdsArchived ?? false)
                        <p class="mt-2 text-sm text-slate-600">This year’s PDS is archived. Contact HR to restore it.</p>
                    @endif
                </div>
            </div>

            <div class="pds-paper w-full min-w-0 overflow-hidden bg-white">
                <div class="pds-official-header hidden border-b border-slate-200 px-6 py-5 text-center">
                    <p class="text-[10px] font-bold">CS Form No. 212</p>
                    <h1 class="text-2xl font-black tracking-widest text-black">PERSONAL DATA SHEET</h1>
                    <p class="text-[10px] font-bold">Revised 2017</p>
                    <p class="mx-auto mt-3 max-w-3xl text-[10px] font-bold leading-relaxed text-left">
                        WARNING: Any misrepresentation made in the Personal Data Sheet and the Work Experience Sheet shall cause the filing of administrative/criminal case/s against the person concerned. Print legibly. Tick appropriate boxes and indicate N/A if not applicable.
                    </p>
                </div>

                <!-- Tab Navigation -->
                <div class="border-b border-slate-200 print:hidden">
                    <nav class="flex items-center gap-4 overflow-x-auto px-3 pt-4 sm:px-4 lg:px-5" aria-label="PDS sections">
                        <button @click="tab = 'personal'" :class="tab === 'personal' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            I. Personal Information
                        @if(isset($pdsChangedTabs['personal']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'family'" :class="tab === 'family' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            II. Family Background
                        @if(isset($pdsChangedTabs['family']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'education'" :class="tab === 'education' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            III. Education
                        @if(isset($pdsChangedTabs['education']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'eligibility'" :class="tab === 'eligibility' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            IV. Eligibility
                        @if(isset($pdsChangedTabs['eligibility']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'work'" :class="tab === 'work' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            V. Work Experience
                        @if(isset($pdsChangedTabs['work']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'voluntary'" :class="tab === 'voluntary' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            VI. Voluntary Work
                        @if(isset($pdsChangedTabs['voluntary']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'training'" :class="tab === 'training' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            VII. L&D
                        @if(isset($pdsChangedTabs['training']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'otherinfo'" :class="tab === 'otherinfo' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            VIII. Other Information
                        @if(isset($pdsChangedTabs['otherinfo']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                        <button @click="tab = 'declaration'" :class="tab === 'declaration' ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800'" class="shrink-0 whitespace-nowrap border-b-2 px-1 pb-3 text-xs font-black uppercase tracking-[0.16em] transition-all duration-200">
                            IX. Declaration
                        @if(isset($pdsChangedTabs['declaration']))<span data-pds-change-dot class="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle" role="img" aria-label="Section has changes"></span>@endif
                        </button>
                    </nav>
                </div>

                <!-- Validation Errors -->
                @if ($errors->any())
                    <div class="p-6 bg-red-50 border-b-2 border-red-100">
                        <div class="flex items-center gap-2 mb-2">
                            <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <h3 class="text-sm font-black text-red-800 uppercase tracking-widest">PDS Incomplete</h3>
                        </div>
                        <ul class="list-disc list-inside text-xs font-bold text-red-600 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if(!($isReadOnly ?? false))
                    <form id="pds-data-fields" action="{{ route('pds.update') }}" method="POST" novalidate @submit="if (!editing) $event.preventDefault()" class="pds-form-body min-w-0 px-4 pb-6 pt-4 sm:px-5" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="year" value="{{ $selectedYear }}">
                        <fieldset :disabled="!editing" @disabled(!$errors->any()) class="w-full min-w-0 max-w-full border-0 p-0 m-0">
                @else
                    <div id="pds-data-fields" class="pds-form-body min-w-0 px-4 pb-6 pt-4 sm:px-5">
                        <fieldset disabled class="w-full min-w-0 max-w-full border-0 p-0 m-0">
                @endif

                    <!-- Section I: Personal Information -->
                    <div x-show="tab === 'personal'" x-cloak class="space-y-8 animate-fade-in">
                        <!-- SECTION I: PERSONAL INFORMATION -->
                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Personal Information</h3>
                                </div>
                                @php $personalReview = $employee->pdsSectionReviews->where('section_name', 'Personal Information')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                            </div>

                            <div class="space-y-8">
                                <div class="pds-field-table pds-field-table-4">
                                    <!-- 1. Surname -->
                                    <div class="space-y-1">
                                        <x-input-label value="Surname" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                        <x-text-input class="block w-full text-sm font-bold border-gray-100 bg-gray-50/30" name="personal[surname]" :value="old('personal.surname', $employee->pdsPersonal?->surname ?? $employee->lastname)" />
                                    </div>
                                    <!-- 2. First Name & Extension -->
                                    <div class="contents">
                                        <div class="space-y-1">
                                            <x-input-label value="First Name" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input class="block w-full text-sm font-bold border-gray-100 bg-gray-50/30" name="personal[firstname]" :value="old('personal.firstname', $employee->pdsPersonal?->firstname ?? $employee->firstname)" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Middle Name" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input class="block w-full text-sm font-bold border-gray-100 bg-gray-50/30" name="personal[middlename]" :value="old('personal.middlename', $employee->pdsPersonal?->middlename ?? $employee->middlename)" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Extension (JR., SR)" class="text-[9px] font-black uppercase text-gray-400 tracking-tighter" />
                                            <select name="personal[name_extension]" class="w-full rounded-xl border-gray-100 text-sm font-bold">
                                                <option value="">Select extension</option>
                                                @foreach($utilityOptionSets['name_extensions'] as $option)
                                                    <option value="{{ $option->value }}" {{ old('personal.name_extension', $employee->pdsPersonal?->name_extension) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <!-- 3. DOB & 4. POB -->
                                    <div class="contents">
                                        <div class="space-y-1">
                                            <x-input-label value="Date of Birth" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="block w-full text-sm font-bold border-gray-100" name="personal[date_of_birth]" :value="old('personal.date_of_birth', $employee->pdsPersonal?->date_of_birth)" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Place of Birth" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input class="block w-full text-sm font-bold border-gray-100" name="personal[place_of_birth]" :value="old('personal.place_of_birth', $employee->pdsPersonal?->place_of_birth)" />
                                        </div>
                                    </div>

                                    <!-- 5. Sex & 6. Civil Status -->
                                    <div class="contents">
                                        <div class="space-y-1">
                                            <x-input-label value="Sex" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <select name="personal[sex]" class="w-full border-gray-100 focus:border-indigo-500 focus:ring-indigo-500 rounded-xl shadow-sm text-sm font-bold">
                                                <option value="">Select</option>
                                                <option value="Male" {{ old('personal.sex', $employee->pdsPersonal?->sex) == 'Male' ? 'selected' : '' }}>Male</option>
                                                <option value="Female" {{ old('personal.sex', $employee->pdsPersonal?->sex) == 'Female' ? 'selected' : '' }}>Female</option>
                                            </select>
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Civil Status" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            @php
                                                $currCivilStatus = strtolower(old('personal.civil_status', $employee->pdsPersonal?->civil_status ?? ''));
                                            @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                            <select name="personal[civil_status]" class="w-full border-gray-100 focus:border-indigo-500 focus:ring-indigo-500 rounded-xl shadow-sm text-sm font-bold">
                                                <option value="">Select</option>
                                                @foreach($utilityOptionSets['civil_statuses'] as $option)
                                                    <option value="{{ $option->value }}" {{ old('personal.civil_status', $employee->pdsPersonal?->civil_status) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <!-- 7. Height, 8. Weight, 9. Blood -->
                                    <div class="contents">
                                        <div class="space-y-1">
                                            <x-input-label value="Height (cm)" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input class="block w-full text-sm font-bold border-gray-100" name="personal[height_m]" :value="old('personal.height_m', \App\Support\PdsFormatter::heightCm($employee->pdsPersonal?->height_m, ''))" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Weight (kg)" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <x-text-input class="block w-full text-sm font-bold border-gray-100" name="personal[weight_kg]" :value="old('personal.weight_kg', $employee->pdsPersonal?->weight_kg)" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Blood Type" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <select name="personal[blood_type]" class="w-full rounded-xl border-gray-100 text-sm font-bold">
                                                <option value="">Select blood type</option>
                                                @foreach($utilityOptionSets['blood_types'] as $option)
                                                    <option value="{{ $option->value }}" {{ old('personal.blood_type', $employee->pdsPersonal?->blood_type) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <!-- IDs 10-15 -->
                                    <div class="col-span-full border-t border-slate-100 pt-4">
                                        <div class="pds-field-table pds-field-table-4">
                                        <div class="space-y-1"><x-input-label value="UMID ID NO." class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[umid_no]" x-model="umid_no" @input="umid_no = formatUmidNo($event.target.value)" placeholder="0000-0000000-0" inputmode="numeric" maxlength="14" /></div>
                                        <div class="space-y-1"><x-input-label value="PAG-IBIG ID NO." class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[pagibig_id_no]" x-model="pagibig_id_no" @input="pagibig_id_no = formatPagibigIdNo($event.target.value)" placeholder="0000-0000-0000" inputmode="numeric" maxlength="14" /></div>
                                        <div class="space-y-1"><x-input-label value="PHILHEALTH NO." class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[philhealth_no]" x-model="philhealth_no" @input="philhealth_no = formatPhilhealthNo($event.target.value)" placeholder="01-234567890-1" inputmode="numeric" maxlength="14" /></div>
                                        <div class="space-y-1"><x-input-label value="SSS NO." class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[sss_no]" x-model="sss_no" @input="sss_no = formatSssNo($event.target.value)" placeholder="00-0000000-0" inputmode="numeric" maxlength="12" /></div>
                                        <div class="space-y-1"><x-input-label value="PhilSys No. (PSN)" class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[philsys_no]" x-model="philsys_no" @input="philsys_no = formatPhilsysNo($event.target.value)" placeholder="0000-0000-0000-0000" inputmode="numeric" maxlength="19" /></div>
                                        <div class="space-y-1"><x-input-label value="TIN NO." class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[tin_no]" x-model="tin_no" @input="tin_no = formatTinNo($event.target.value)" placeholder="000-000-000-000" inputmode="numeric" maxlength="15" /></div>
                                            <div class="space-y-1"><x-input-label value="AGENCY EMPLOYEE NO." class="text-[9px] font-black text-gray-400" /><x-text-input placeholder="N/A" class="w-full text-xs font-bold border-gray-100" name="personal[agency_employee_no]" :value="old('personal.agency_employee_no', $employee->pdsPersonal?->agency_employee_no)" /></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="space-y-8">
                                    <!-- 16. Citizenship -->
                                    <div class="space-y-4 border-t border-slate-100 pt-5">
                                        <x-input-label value="Citizenship" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                        <div class="flex gap-6 items-center">
                                            <label class="inline-flex items-center">
                                                <input type="radio" name="personal[citizenship]" value="Filipino" class="text-indigo-600 focus:ring-indigo-500" {{ (old('personal.citizenship', $employee->pdsPersonal?->citizenship) == 'Filipino') ? 'checked' : '' }}>
                                                <span class="ml-2 text-xs font-bold text-gray-700">Filipino</span>
                                            </label>
                                            <label class="inline-flex items-center">
                                                <input type="radio" name="personal[citizenship]" value="Dual Citizenship" class="text-indigo-600 focus:ring-indigo-500" {{ old('personal.citizenship', $employee->pdsPersonal?->citizenship) == 'Dual Citizenship' ? 'checked' : '' }}>
                                                <span class="ml-2 text-xs font-bold text-gray-700">Dual Citizenship</span>
                                            </label>
                                        </div>
                                        <div class="grid grid-cols-2 gap-4">
                                            <select name="personal[citizenship_type]" class="w-full border-gray-100 rounded-xl text-[10px] font-bold">
                                                <option value="">By Birth / Naturalization</option>
                                                @foreach($utilityOptionSets['citizenship_types'] as $option)
                                                    <option value="{{ $option->value }}" {{ old('personal.citizenship_type', $employee->pdsPersonal?->citizenship_type) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                                @endforeach
                                            </select>
                                            <select name="personal[citizenship_country]" class="w-full rounded-xl border-gray-100 text-[10px] font-bold">
                                                <option value="">Country</option>
                                                @foreach($utilityOptionSets['countries'] as $option)
                                                    <option value="{{ $option->value }}" {{ old('personal.citizenship_country', $employee->pdsPersonal?->citizenship_country) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <!-- 17. Residential Address -->
                                    <div class="border-t border-slate-100 pt-5">
                                        <x-input-label value="Residential Address" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                        <div class="pds-field-table pds-field-table-4 mt-5">
                                            <x-text-input placeholder="House/Block/Lot No." class="text-xs font-bold" name="personal[res_house_no]" :value="old('personal.res_house_no', $employee->pdsPersonal?->res_house_no)" />
                                            <x-text-input placeholder="Street" class="text-xs font-bold" name="personal[res_street]" :value="old('personal.res_street', $employee->pdsPersonal?->res_street)" />
                                            <x-text-input placeholder="Subdivision/Village" class="text-xs font-bold" name="personal[res_subdivision]" :value="old('personal.res_subdivision', $employee->pdsPersonal?->res_subdivision)" />
                                            <select name="personal[res_region]" x-model="addresses.res_region" @change="resetAddress('res', 'region')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Region</option>
                                                <template x-for="option in locationOptions.regions" :key="`res-region-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.res_region || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[res_province]" x-model="addresses.res_province" @change="resetAddress('res', 'province')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Province</option>
                                                <template x-for="option in provinceOptions('res')" :key="`res-province-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.res_province || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[res_city]" x-model="addresses.res_city" @change="resetAddress('res', 'city')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">City / Municipality</option>
                                                <template x-for="option in cityOptions('res')" :key="`res-city-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.res_city || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[res_barangay]" x-model="addresses.res_barangay" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Barangay</option>
                                                <template x-for="option in barangayOptions('res')" :key="`res-barangay-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.res_barangay || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <input type="text" placeholder="Zip Code" class="address-combobox text-xs font-bold" name="personal[res_zip_code]" x-model="addresses.res_zip_code" />
                                        </div>
                                    </div>

                                    <!-- 18. Permanent Address -->
                                    <div class="border-t border-slate-100 pt-5">
                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                            <x-input-label value="Permanent Address" :required="true" class="text-[10px] font-black uppercase text-gray-500 tracking-wider" />
                                            <label class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                                <input type="checkbox" id="sameAsResidentialAddress" @change="if ($event.target.checked) copyResidentialAddress()" class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-500">
                                                Same as residential address
                                            </label>
                                        </div>
                                        <div class="pds-field-table pds-field-table-4 mt-5">
                                            <x-text-input placeholder="House/Block/Lot No." class="text-xs font-bold" name="personal[perm_house_no]" :value="old('personal.perm_house_no', $employee->pdsPersonal?->perm_house_no)" />
                                            <x-text-input placeholder="Street" class="text-xs font-bold" name="personal[perm_street]" :value="old('personal.perm_street', $employee->pdsPersonal?->perm_street)" />
                                            <x-text-input placeholder="Subdivision/Village" class="text-xs font-bold" name="personal[perm_subdivision]" :value="old('personal.perm_subdivision', $employee->pdsPersonal?->perm_subdivision)" />
                                            <select name="personal[perm_region]" x-model="addresses.perm_region" @change="resetAddress('perm', 'region')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Region</option>
                                                <template x-for="option in locationOptions.regions" :key="`perm-region-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.perm_region || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[perm_province]" x-model="addresses.perm_province" @change="resetAddress('perm', 'province')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Province</option>
                                                <template x-for="option in provinceOptions('perm')" :key="`perm-province-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.perm_province || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[perm_city]" x-model="addresses.perm_city" @change="resetAddress('perm', 'city')" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">City / Municipality</option>
                                                <template x-for="option in cityOptions('perm')" :key="`perm-city-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.perm_city || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <select name="personal[perm_barangay]" x-model="addresses.perm_barangay" class="rounded-xl border-gray-100 text-xs font-bold">
                                                <option value="">Barangay</option>
                                                <template x-for="option in barangayOptions('perm')" :key="`perm-barangay-${option.value}`">
                                                    <option :value="option.value" :selected="String(addresses.perm_barangay || '') === String(option.value)" x-text="option.label"></option>
                                                </template>
                                            </select>
                                            <input type="text" placeholder="Zip Code" class="address-combobox text-xs font-bold" name="personal[perm_zip_code]" x-model="addresses.perm_zip_code" />
                                        </div>
                                    </div>

                                    <!-- 19-21 Contact -->
                                    <div class="pds-field-table pds-field-table-3 border-t border-slate-100 pt-4">
                                        <div class="space-y-1"><x-input-label value="Telephone No." class="text-[9px] font-black text-gray-400" /><x-text-input placeholder="N/A" class="w-full text-xs font-bold border-gray-100" name="personal[telephone_no]" :value="old('personal.telephone_no', $employee->pdsPersonal?->telephone_no)" /></div>
                                        <div class="space-y-1">
                                            <x-input-label value="Mobile No." :required="true" class="text-[9px] font-black text-gray-400" />
                                            <input
                                                type="text"
                                                class="w-full text-xs font-bold border-gray-100"
                                                name="personal[mobile_no]"
                                                x-model="mobile_no"
                                                @input="normalizeMobileNumber()"
                                                inputmode="numeric"
                                                maxlength="13"
                                                placeholder="09XX-XXX-XXXX"
                                            />
                                        </div>
                                        <div class="space-y-1"><x-input-label value="E-mail Address" :required="true" class="text-[9px] font-black text-gray-400" /><x-text-input class="w-full text-xs font-bold border-gray-100" name="personal[email_address]" :value="old('personal.email_address', $employee->pdsPersonal?->email_address)" /></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section II: Family Background -->
                    <div x-show="tab === 'family'" x-cloak class="space-y-8 animate-fade-in">
                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Family Background</h3>
                                </div>
                                @php $familyReview = $employee->pdsSectionReviews->where('section_name', 'Family Background')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                                <div class="space-y-1"><x-input-label value="Spouse Surname" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[spouse_surname]" :value="$employee->pdsFamily?->spouse_surname" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse First Name" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[spouse_firstname]" :value="$employee->pdsFamily?->spouse_firstname" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse Extension" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><select name="family[spouse_extension]" class="block w-full rounded-xl border-gray-100 text-sm font-bold"><option value="">Select extension</option>@foreach($utilityOptionSets['name_extensions'] as $option)<option value="{{ $option->value }}" {{ old('family.spouse_extension', $employee->pdsFamily?->spouse_extension) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>@endforeach</select></div>
                                <div class="space-y-1"><x-input-label value="Occupation" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[spouse_occupation]" :value="$employee->pdsFamily?->spouse_occupation" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse Middle Name" /><x-text-input placeholder="N/A" class="block w-full text-sm" name="family[spouse_middlename]" :value="old('family.spouse_middlename', $employee->pdsFamily?->spouse_middlename)" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse Employer / Business" /><x-text-input placeholder="N/A" class="block w-full text-sm" name="family[spouse_employer]" :value="old('family.spouse_employer', $employee->pdsFamily?->spouse_employer)" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse Business Address" /><x-text-input placeholder="N/A" class="block w-full text-sm" name="family[spouse_business_address]" :value="old('family.spouse_business_address', $employee->pdsFamily?->spouse_business_address)" /></div>
                                <div class="space-y-1"><x-input-label value="Spouse Telephone No." /><x-text-input placeholder="N/A" class="block w-full text-sm" name="family[spouse_telephone_no]" :value="old('family.spouse_telephone_no', $employee->pdsFamily?->spouse_telephone_no)" /></div>
                            </div>

                            <!-- Father & Mother -->
                            <div class="mt-6 grid grid-cols-1 md:grid-cols-4 gap-6 border-t border-slate-100 pt-5">
                                <div class="space-y-1"><x-input-label value="Father's Surname" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[father_surname]" :value="old('family.father_surname', $employee->pdsFamily?->father_surname)" /></div>
                                <div class="space-y-1"><x-input-label value="Father's First Name" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[father_firstname]" :value="old('family.father_firstname', $employee->pdsFamily?->father_firstname)" /></div>
                                <div class="space-y-1"><x-input-label value="Father's Middle Name" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[father_middlename]" :value="old('family.father_middlename', $employee->pdsFamily?->father_middlename)" /></div>
                                <div class="space-y-1"><x-input-label value="Father's Extension" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><select name="family[father_extension]" class="block w-full rounded-xl border-gray-100 text-sm font-bold"><option value="">Select extension</option>@foreach($utilityOptionSets['name_extensions'] as $option)<option value="{{ $option->value }}" {{ old('family.father_extension', $employee->pdsFamily?->father_extension) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>@endforeach</select></div>

                                <div class="space-y-1"><x-input-label value="Mother's Maiden Surname" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[mother_maiden_surname]" :value="old('family.mother_maiden_surname', $employee->pdsFamily?->mother_maiden_surname)" /></div>
                                <div class="space-y-1"><x-input-label value="Mother's First Name" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[mother_firstname]" :value="old('family.mother_firstname', $employee->pdsFamily?->mother_firstname)" /></div>
                                <div class="space-y-1"><x-input-label value="Mother's Middle Name" class="text-[9px] font-black uppercase text-gray-400 tracking-[0.2em]" /><x-text-input placeholder="N/A" class="block w-full text-sm font-bold border-gray-100" name="family[mother_middlename]" :value="old('family.mother_middlename', $employee->pdsFamily?->mother_middlename)" /></div>
                            </div>

                            <!-- Dynamic Children Rows -->
                            <div class="mt-7 border-t border-slate-100 pt-5">
                                <div class="flex justify-between items-center mb-4">
                                    <h4 class="font-black text-gray-700 uppercase text-[10px] tracking-widest">Children</h4>
                                    <button type="button" @click="children.push({fullname: '', date_of_birth: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-white border border-indigo-200 text-indigo-700 px-3 py-1.5 rounded-lg hover:bg-indigo-50 transition">+ Add Child</button>
                                </div>
                                <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                    <table class="pds-repeat-table pds-children-table w-full table-fixed text-xs" style="min-width: 620px">
                                    <colgroup><col><col style="width:160px"><col style="width:28px"></colgroup>
                                    <thead>
                                            <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                                <th class="px-4 py-2">Full Name</th>
                                                <th class="px-4 py-2">Date of Birth</th>
                                                <th class="px-4 py-2 w-10"></th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50">
                                            <template x-for="(child, index) in children" :key="rowKey(child)">
                                                <tr>
                                                    <td class="px-2 py-1"><x-text-input placeholder="Juan Dela Cruz" class="w-full text-xs font-bold border-transparent focus:border-indigo-100 focus:ring-0" x-model="child.fullname" ::name="`children[${index}][fullname]`" /></td>
                                                    <td class="px-2 py-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-xs font-bold border-transparent focus:border-indigo-100 focus:ring-0" x-model="child.date_of_birth" ::name="`children[${index}][date_of_birth]`" /></td>
                                                    <td class="px-2 py-1"><button type="button" @click="children.splice(index, 1)" class="text-red-400 hover:text-red-600 font-bold transition">&times;</button></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section III: Education -->
                    <div x-show="tab === 'education'" x-cloak class="space-y-8 animate-fade-in">
                         <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Educational Background</h3>
                                </div>
                                <div class="flex items-center gap-2">
                                    @php $educationReview = $employee->pdsSectionReviews->where('section_name', 'Educational Background')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                    <button type="button" @click="education.push({level: '', school_name: '', course: '', period_from: '', period_to: '', highest_level: '', year_graduated: '', honors: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Row</button>
                                </div>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-education-table w-full table-fixed text-xs" style="min-width: 760px">
                                    <colgroup><col style="width:13%"><col style="width:24%"><col style="width:20%"><col style="width:9%"><col style="width:9%"><col style="width:11%"><col style="width:14%"><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-2 py-3 border-r border-gray-50">Level <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-2 py-3 border-r border-gray-50">School Name <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-2 py-3 border-r border-gray-50">Course <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-2 py-3 border-r border-gray-50" title="Period of Attendance: Start Year">From (Year)</th>
                                            <th class="px-2 py-3 border-r border-gray-50" title="Period of Attendance: End Year">To (Year)</th>
                                            <th class="px-2 py-3 border-r border-gray-50" title="Year Graduated">Year Graduated</th>
                                            <th class="px-2 py-3 border-r border-gray-50">Honors</th>
                                            <th class="px-2 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold text-gray-800">
                                        <template x-for="(edu, index) in education" :key="rowKey(edu)">
                                            <tr>
                                                <td class="p-1"><input type="hidden" :name="`education[${index}][highest_level]`" :value="edu.highest_level ?? ''"><select class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.level" :name="`education[${index}][level]`"><option value="">Select</option>@foreach($utilityOptionSets['education_levels'] as $option)<option value="{{ $option->value }}">{{ $option->label }}</option>@endforeach</select></td>
                                                <td class="p-1"><x-text-input class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.school_name" ::name="`education[${index}][school_name]`" /></td>
                                                <td class="p-1"><x-text-input class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.course" ::name="`education[${index}][course]`" /></td>
                                                <td class="p-1"><x-text-input placeholder="e.g. 2018" class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.period_from" ::name="`education[${index}][period_from]`" /></td>
                                                <td class="p-1"><x-text-input placeholder="e.g. 2022" class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.period_to" ::name="`education[${index}][period_to]`" /></td>
                                                <td class="p-1"><select class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.year_graduated" :name="`education[${index}][year_graduated]`"><option value="">Select</option>@foreach($yearOptions as $year)<option value="{{ $year }}">{{ $year }}</option>@endforeach</select></td>
                                                <td class="p-1"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent focus:border-indigo-100 bg-transparent px-2" x-model="edu.honors" ::name="`education[${index}][honors]`" /></td>
                                                <td class="p-1 text-center"><button type="button" @click="education.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Section IV: Civil Service Eligibility -->
                    <div x-show="tab === 'eligibility'" x-cloak class="space-y-8 animate-fade-in">
                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Civil Service Eligibility</h3>
                                </div>
                                <div class="flex items-center gap-2">
                                    @php $eligibilityReview = $employee->pdsSectionReviews->where('section_name', 'Civil Service Eligibility')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                    <button type="button" @click="eligibility.push({title: '', rating: '', date_of_exam: '', place_of_exam: '', license_number: '', license_validity: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Eligibility</button>
                                </div>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-eligibility-table w-full table-fixed text-xs" style="min-width: 600px">
                                    <colgroup><col><col style="width:130px"><col style="width:160px"><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-4 py-3">Eligibility Title <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">Rating</th>
                                            <th class="px-4 py-3">Date</th>
                                            <th class="px-4 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        <template x-for="(eli, index) in eligibility" :key="rowKey(eli)">
                                            <tr>
                                                <td class="p-1"><input type="hidden" :name="`eligibility[${index}][place_of_exam]`" :value="eli.place_of_exam ?? ''"><input type="hidden" :name="`eligibility[${index}][license_number]`" :value="eli.license_number ?? ''"><input type="hidden" :name="`eligibility[${index}][license_validity]`" :value="eli.license_validity ?? ''"><select class="w-full text-[10px] font-bold border-transparent px-3" x-model="eli.title" :name="`eligibility[${index}][title]`"><option value="">Select</option>@foreach($utilityOptionSets['eligibility_titles'] as $option)<option value="{{ $option->value }}">{{ $option->label }}</option>@endforeach</select></td>
                                                <td class="p-1"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent px-3" x-model="eli.rating" ::name="`eligibility[${index}][rating]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="eli.date_of_exam" ::name="`eligibility[${index}][date_of_exam]`" /></td>
                                                <td class="p-1 text-center"><button type="button" @click="eligibility.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Section V: Work Experience -->
                    <div x-show="tab === 'work'" x-cloak class="space-y-8 animate-fade-in">
                         <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Work Experience</h3>
                                </div>
                                <div class="flex items-center gap-2">
                                    @php $workReview = $employee->pdsSectionReviews->where('section_name', 'Work Experience')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                    <button type="button" @click="work.push({date_from: '', date_to: '', position_title: '', company: '', monthly_salary: '', salary_grade: '', appointment_status: '', is_gov_service: 0})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Work</button>
                                </div>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-work-table w-full table-fixed text-xs" style="min-width: 1220px">
                                    <colgroup><col style="width:128px"><col style="width:128px"><col><col style="width:185px"><col style="width:120px"><col style="width:82px"><col style="width:76px"><col style="width:96px"><col style="width:132px"><col style="width:86px"><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-4 py-3">From <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">To</th>
                                            <th class="px-4 py-3">Position <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">Company <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">Salary <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">Salary Grade</th>
                                            <th class="px-2 py-3">Step</th>
                                            <th class="px-2 py-3">Salary Year</th>
                                            <th class="px-4 py-3">Appointment Status</th>
                                            <th class="px-4 py-3">Gov Service</th>
                                            <th class="px-4 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        <template x-for="(w, index) in work" :key="rowKey(w)">
                                            <tr>
                                                <td class="p-1"><input type="hidden" :name="`work_experience[${index}][hr_salary_assignment]`" :value="w.hr_salary_assignment ? 1 : 0"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.date_from" ::name="`work_experience[${index}][date_from]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.date_to" ::name="`work_experience[${index}][date_to]`" /></td>
                                                <td class="p-1"><x-text-input class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.position_title" ::title="w.position_title" ::name="`work_experience[${index}][position_title]`" /></td>
                                                <td class="p-1"><x-text-input class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.company" ::title="w.company" ::name="`work_experience[${index}][company]`" /></td>
                                                <td class="p-1"><div class="relative"><span aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-2 z-10 flex items-center text-xs font-semibold text-slate-500">₱</span><x-text-input type="text" inputmode="decimal" style="padding-left: 1.5rem !important;" class="w-full text-[10px] font-bold border-transparent pr-2" x-money="w.monthly_salary" ::readonly="!!salaryRateFor(w)" ::name="`work_experience[${index}][monthly_salary]`" /></div></td>
                                                <td class="p-1"><select class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.salary_grade" @change="applySalaryRate(w)" :name="`work_experience[${index}][salary_grade]`"><option value="">SG</option>@foreach($utilityOptionSets['salary_grades'] as $option)<option value="{{ $option->value }}">{{ $option->label }}</option>@endforeach</select></td>
                                                <td class="p-1"><select class="w-full text-[10px] border-transparent px-2" x-model="w.salary_step" @change="applySalaryRate(w)" :name="`work_experience[${index}][salary_step]`"><option value="">Step</option>@foreach($utilityOptionSets['step_increments'] as $option)<option value="{{ $option->value }}">{{ $option->label }}</option>@endforeach</select></td>
                                                <td class="p-1"><select class="w-full text-[10px] border-transparent px-2" x-model="w.salary_schedule_year" @change="applySalaryRate(w)" :name="`work_experience[${index}][salary_schedule_year]`"><option value="">Select year</option>@foreach($salaryScheduleYears as $salaryYear)<option value="{{ $salaryYear }}">{{ $salaryYear }}</option>@endforeach</select><span x-show="w.salary_grade && w.salary_step && w.salary_schedule_year && !salaryRateFor(w)" class="block text-[9px] text-red-600">No salary rate in Utilities</span></td>
                                                <td class="p-1"><select class="w-full text-[10px] font-bold border-transparent px-3" x-model="w.appointment_status" :name="`work_experience[${index}][appointment_status]`"><option value="">Status</option>@foreach($utilityOptionSets['appointment_statuses'] as $option)<option value="{{ $option->value }}">{{ $option->label }}</option>@endforeach</select></td>
                                                <td class="p-1"><select class="w-full text-[10px] font-bold border-transparent px-3" x-model.number="w.is_gov_service" :name="`work_experience[${index}][is_gov_service]`"><option value="">Select</option><option value="1">Yes</option><option value="0">No</option></select></td>
                                                <td class="p-1 text-center"><button type="button" @click="work.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Section VI: Voluntary Work -->
                    <div x-show="tab === 'voluntary'" x-cloak class="space-y-8 animate-fade-in">
                         <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Voluntary Work or Involvement</h3>
                                </div>
                                <button type="button" @click="voluntary.push({organization_name: '', date_from: '', date_to: '', number_of_hours: '', position: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Voluntary Work</button>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-voluntary-table w-full table-fixed text-xs" style="min-width: 760px">
                                    <colgroup><col><col style="width:132px"><col style="width:132px"><col style="width:80px"><col style="width:190px"><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-4 py-3">Organization <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">From</th>
                                            <th class="px-4 py-3">To</th>
                                            <th class="px-4 py-3">Hours</th>
                                            <th class="px-4 py-3">Position / Nature of Work</th>
                                            <th class="px-4 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        <template x-for="(vol, index) in voluntary" :key="rowKey(vol)">
                                            <tr>
                                                <td class="p-1"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent px-3" x-model="vol.organization_name" ::name="`voluntary[${index}][organization_name]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="vol.date_from" ::name="`voluntary[${index}][date_from]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="vol.date_to" ::name="`voluntary[${index}][date_to]`" /></td>
                                                <td class="p-1"><x-text-input type="number" class="w-full text-[10px] font-bold border-transparent px-3" x-model="vol.number_of_hours" ::name="`voluntary[${index}][number_of_hours]`" /></td>
                                                <td class="p-1"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent px-3" x-model="vol.position" ::name="`voluntary[${index}][position]`" /></td>
                                                <td class="p-1 text-center"><button type="button" @click="voluntary.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Section VII: Learning and Development -->
                    <div x-show="tab === 'training'" x-cloak class="space-y-8 animate-fade-in">
                         <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">L&D / Training Interventions</h3>
                                </div>
                                <div class="flex items-center gap-2">
                                    @php $trainingReview = $employee->pdsSectionReviews->where('section_name', 'Training')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                    <button type="button" @click="training.push({title: '', date_from: '', date_to: '', number_of_hours: '', attachment_path: '', type: '', conducted_by: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Training</button>
                                </div>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-training-table w-full table-fixed text-xs" style="min-width: 740px">
                                    <colgroup><col><col style="width:132px"><col style="width:132px"><col style="width:210px"><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-4 py-3">Title of Program <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">From <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            <th class="px-4 py-3">To <span class="text-red-500 font-bold ml-0.5">*</span></th>
                                            {{-- Change: replaced Hours with Attachment for PDS training records. --}}
                                            <th class="px-4 py-3">Attachment</th>
                                            <th class="px-4 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        <template x-for="(t, index) in training" :key="rowKey(t)">
                                            <tr>
                                                <td class="p-1"><input type="hidden" :name="`training[${index}][number_of_hours]`" :value="t.number_of_hours ?? ''"><input type="hidden" :name="`training[${index}][type]`" :value="t.type ?? ''"><input type="hidden" :name="`training[${index}][conducted_by]`" :value="t.conducted_by ?? ''"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent px-3" x-model="t.title" ::name="`training[${index}][title]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="t.date_from" ::name="`training[${index}][date_from]`" /></td>
                                                <td class="p-1"><x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-[10px] font-bold border-transparent px-3" x-model="t.date_to" ::name="`training[${index}][date_to]`" /></td>
                                                <td class="p-1">
                                                    <input type="hidden" :name="`training[${index}][existing_attachment_path]`" :value="t.attachment_path || ''">
                                                    <input type="file" :name="`training[${index}][attachment]`" accept=".pdf,application/pdf" class="block w-full text-[10px] font-bold text-gray-500 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-[10px] file:font-black file:uppercase file:tracking-widest file:text-indigo-700 hover:file:bg-indigo-100">
                                                    <template x-if="t.attachment_path">
                                                        <a :href="`/supporting-documents/open?path=${encodeURIComponent(t.attachment_path)}`" target="_blank" class="mt-1 inline-flex text-[10px] font-black uppercase tracking-widest text-indigo-600 hover:text-indigo-800">
                                                            View current file
                                                        </a>
                                                    </template>
                                                </td>
                                                <td class="p-1 text-center"><button type="button" @click="training.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Section VIII: Other Information -->
                    <div x-show="tab === 'otherinfo'" x-cloak class="space-y-8 animate-fade-in">
                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Other Information</h3>
                                </div>
                                <button type="button" @click="others.push({type: 'Skill', description: ''})" class="text-[9px] font-black uppercase tracking-[0.1em] bg-indigo-700 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-800 transition">+ Add Info</button>
                            </div>
                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="pds-repeat-table pds-other-table w-full table-fixed text-xs" style="min-width: 680px">
                                    <colgroup><col style="width:240px"><col><col style="width:28px"></colgroup>
                                    <thead>
                                        <tr class="text-left text-[9px] font-black uppercase text-gray-400 bg-gray-50">
                                            <th class="px-4 py-3">Type</th>
                                            <th class="px-4 py-3">Details</th>
                                            <th class="px-4 py-3 w-8"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        <template x-for="(other, index) in others" :key="rowKey(other)">
                                            <tr>
                                                <td class="p-1">
                                                    <select class="w-full text-[10px] font-bold border-transparent px-3" x-model="other.type" :name="`others[${index}][type]`">
                                                        <option value="Skill">Special Skill / Hobby</option>
                                                        <option value="Distinction">Non-Academic Distinction</option>
                                                        <option value="Membership">Membership in Association</option>
                                                    </select>
                                                </td>
                                                <td class="p-1"><x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-transparent px-3" x-model="other.description" ::name="`others[${index}][description]`" /></td>
                                                <td class="p-1 text-center"><button type="button" @click="others.splice(index, 1)" class="text-red-400 hover:text-red-600">&times;</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">References</h3>
                                </div>
                                @php $referenceReview = $employee->pdsSectionReviews->where('section_name', 'References')->first(); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                            </div>
                            <div class="grid grid-cols-1 gap-6 border-t border-slate-100 pt-5 md:grid-cols-3">
                                <template x-for="(ref, index) in references" :key="index">
                                    <div class="space-y-3">
                                        <div class="space-y-1">
                                            <x-input-label value="Name" class="text-[9px] font-black uppercase text-gray-400 tracking-widest" />
                                            <x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-gray-50 focus:border-indigo-100" x-model="ref.name" ::name="`references[${index}][name]`" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Office Address" class="text-[9px] font-black uppercase text-gray-400 tracking-widest" />
                                            <x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-gray-50 focus:border-indigo-100" x-model="ref.address" ::name="`references[${index}][address]`" />
                                        </div>
                                        <div class="space-y-1">
                                            <x-input-label value="Telephone / Email" class="text-[9px] font-black uppercase text-gray-400 tracking-widest" />
                                            <x-text-input placeholder="N/A" class="w-full text-[10px] font-bold border-gray-50 focus:border-indigo-100" x-model="ref.telephone_no" ::name="`references[${index}][telephone_no]`" />
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>



                    <!-- Section IX: Questions, Declaration, ID, Photo, and Signature -->
                    <div x-show="tab === 'declaration'" x-cloak class="space-y-8 animate-fade-in">
                        <div>
                            <div class="pds-section-heading flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-base font-black text-gray-900 uppercase tracking-tight">Questions 34-42, Declaration, ID, Photo, and Signature</h3>
                                </div>
                            </div>

                            @php
                                $questionRows = [
                                    ['key' => 'q34_a', 'label' => '34a. Related by consanguinity or affinity within the third degree?', 'details' => 'q34_details'],
                                    ['key' => 'q34_b', 'label' => '34b. Related by consanguinity or affinity within the fourth degree?', 'details' => 'q34_details'],
                                    ['key' => 'q35_a', 'label' => '35a. Found guilty of any administrative offense?', 'details' => 'q35_details'],
                                    ['key' => 'q35_b', 'label' => '35b. Criminally charged before any court?', 'details' => null],
                                    ['key' => 'q36', 'label' => '36. Convicted of any crime or violation of any law?', 'details' => 'q36_details'],
                                    ['key' => 'q37', 'label' => '37. Separated from service in any mode?', 'details' => 'q37_details'],
                                    ['key' => 'q38_a', 'label' => '38a. Candidate in a national or local election held within the last year?', 'details' => 'q38_a_details'],
                                    ['key' => 'q38_b', 'label' => '38b. Resigned from government service before the last election?', 'details' => 'q38_b_details'],
                                    ['key' => 'q39', 'label' => '39. Acquired immigrant or permanent resident status in another country?', 'details' => 'q39_details'],
                                    ['key' => 'q40_a', 'label' => '40a. Member of an indigenous group?', 'details' => 'q40_a_details'],
                                    ['key' => 'q40_b', 'label' => '40b. Person with disability?', 'details' => 'q40_b_details'],
                                    ['key' => 'q40_c', 'label' => '40c. Solo parent?', 'details' => 'q40_c_details'],
                                ];
                            @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp

                            <div class="overflow-x-auto border-b border-slate-100 px-0.5 pb-3">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="bg-gray-50 text-[9px] font-black uppercase tracking-widest text-gray-400">
                                            <th class="px-4 py-3 text-left">Question</th>
                                            <th class="w-24 px-4 py-3 text-center">Yes</th>
                                            <th class="w-24 px-4 py-3 text-center">No</th>
                                            <th class="px-4 py-3 text-left">Details</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 font-bold">
                                        @foreach($questionRows as $row)
                                            @php $current = old('questionnaire.'.$row['key'], $employee->pdsQuestionnaire?->{$row['key']}); @endphp

    @php
        $yearOptions = range(now()->year, 1950);
    @endphp
                                            <tr>
                                                <td class="px-4 py-3 text-gray-700">{{ $row['label'] }}</td>
                                                <td class="px-4 py-3 text-center"><input type="radio" name="questionnaire[{{ $row['key'] }}]" value="1" {{ (string) $current === '1' ? 'checked' : '' }}></td>
                                                <td class="px-4 py-3 text-center"><input type="radio" name="questionnaire[{{ $row['key'] }}]" value="0" {{ (string) $current === '0' || $current === 0 || $current === false ? 'checked' : '' }}></td>
                                                <td class="px-4 py-3">
                                                    @if($row['key'] === 'q35_b')
                                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                            <x-text-input type="date" max="{{ now('Asia/Manila')->endOfYear()->toDateString() }}" class="w-full text-xs font-bold border-gray-100" name="questionnaire[q35_date_filed]" :value="old('questionnaire.q35_date_filed', $employee->pdsQuestionnaire?->q35_date_filed)" />
                                                            <x-text-input class="w-full text-xs font-bold border-gray-100" name="questionnaire[q35_status]" :value="old('questionnaire.q35_status', $employee->pdsQuestionnaire?->q35_status)" placeholder="Status of case" />
                                                        </div>
                                                    @elseif($row['details'])
                                                        <x-text-input class="w-full text-xs font-bold border-gray-100" name="questionnaire[{{ $row['details'] }}]" :value="old('questionnaire.'.$row['details'], $employee->pdsQuestionnaire?->{$row['details']})" placeholder="N/A if not applicable" />
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
                                <div class="space-y-4 border-t border-slate-100 pt-5">
                                    <h4 class="text-xs font-black uppercase tracking-widest text-gray-500">Government Issued ID <span class="text-red-500 font-bold ml-0.5">*</span></h4>
                                    <select name="gov_id[id_type]" class="w-full rounded-xl border-gray-100 text-xs font-bold">
                                        <option value="">ID Type</option>
                                        @foreach($utilityOptionSets['government_id_types'] as $option)
                                            <option value="{{ $option->value }}" {{ old('gov_id.id_type', $employee->pdsGovId?->id_type) == $option->value ? 'selected' : '' }}>{{ $option->label }}</option>
                                        @endforeach
                                    </select>
                                    <x-text-input class="w-full text-xs font-bold border-gray-100" name="gov_id[id_no]" :value="old('gov_id.id_no', $employee->pdsGovId?->id_no)" placeholder="ID / License / Passport No." />
                                    <x-text-input class="w-full text-xs font-bold border-gray-100" name="gov_id[date_place_issuance]" :value="old('gov_id.date_place_issuance', $employee->pdsGovId?->date_place_issuance)" placeholder="Date / Place of Issuance" />
                                </div>
                                <div class="space-y-4 border-t border-slate-100 pt-5">
                                    <h4 class="text-xs font-black uppercase tracking-widest text-gray-500">Official Photo <span class="text-red-500 font-bold ml-0.5">*</span></h4>
                                    <div class="mx-auto flex h-36 w-28 items-center justify-center overflow-hidden border border-black bg-white text-[10px] font-black uppercase text-gray-400">
                                        <template x-if="photoPreview"><img :src="photoPreview" class="h-full w-full object-cover" alt="PDS photo preview"></template>
                                        <span x-show="!photoPreview">Photo</span>
                                    </div>
                                    <input type="file" name="pds_photo" accept="image/jpeg,image/png,image/jpg" @change="photoPreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : photoPreview" class="block w-full text-[10px] font-bold text-gray-500 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-[10px] file:font-black file:uppercase file:tracking-widest file:text-indigo-700">
                                </div>
                                <div class="space-y-4 border-t border-slate-100 pt-5">
                                    <h4 class="text-xs font-black uppercase tracking-widest text-gray-500">Signature <span class="text-red-500 font-bold ml-0.5">*</span></h4>
                                    <div class="flex h-20 items-center justify-center overflow-hidden border border-black bg-white text-[10px] font-black uppercase text-gray-400">
                                        <template x-if="signaturePreview"><img :src="signaturePreview" class="h-full w-full object-contain" alt="PDS signature preview"></template>
                                        <span x-show="!signaturePreview">Signature</span>
                                    </div>
                                    <input type="file" name="pds_signature" accept="image/png,.png" @change="signaturePreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : signaturePreview" class="block w-full text-[10px] font-bold text-gray-500 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-[10px] file:font-black file:uppercase file:tracking-widest file:text-indigo-700">
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(!($isReadOnly ?? false))
                        </fieldset>
                        <div x-show="editing" x-cloak class="mt-12 flex justify-end gap-3 border-t-2 border-gray-50 pt-8 print:hidden">
                            <a href="{{ route('pds.edit', ['year' => $selectedYear]) }}" class="inline-flex items-center px-6 py-2 bg-white border-2 border-gray-200 rounded-xl font-black text-[10px] uppercase tracking-widest text-gray-500 hover:bg-gray-50 transition duration-150">
                                Cancel
                            </a>
                            <button type="submit" class="inline-flex items-center px-8 py-2.5 bg-indigo-700 border-2 border-indigo-800 rounded-xl font-black text-[10px] uppercase tracking-widest text-white hover:bg-indigo-800 shadow-lg shadow-indigo-100 transition duration-150">
                                Submit PDS Update
                            </button>
                        </div>
                    @endif
                @if(!($isReadOnly ?? false))
                    </form>
                @else
                    </fieldset>
                    </div>
                @endif
            </div>



            @php
                $hrReviewSections = ['personal' => 'Personal Information', 'family' => 'Family Background', 'education' => 'Educational Background', 'eligibility' => 'Civil Service Eligibility', 'work' => 'Work Experience', 'voluntary' => 'Voluntary Work', 'training' => 'Training', 'otherinfo' => 'Other Information', 'declaration' => 'References'];
                $hasPendingHrReview = $employee->pdsSectionReviews->whereIn('section_name', array_values($hrReviewSections))->contains('status', 'pending');
            @endphp
            @if(($isReadOnly ?? false) && $hasPendingHrReview)
                <section data-pds-hr-review class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm print:hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <h3 class="text-base font-bold text-slate-900">HR Review</h3>
                        <form method="POST" action="{{ route('pds-reviews.approve-all', $employee) }}">
                            @csrf <input type="hidden" name="year" value="{{ $selectedYear }}">
                            <button type="submit" data-approval-question="Approve all pending PDS updates?" data-approval-label="Approve All" class="inline-flex items-center gap-2 rounded-lg bg-blue-900 px-5 py-2.5 text-xs font-bold uppercase tracking-wider text-white hover:bg-blue-800"><i class="fa-solid fa-check" aria-hidden="true"></i>Approve All</button>
                        </form>
                    </div>
                    @foreach($hrReviewSections as $reviewTab => $sectionName)
                        @php
                            $sectionReview = $employee->pdsSectionReviews->firstWhere('section_name', $sectionName);
                            $changedLabels = $pdsReviewUpdates[$reviewTab] ?? [];
                        @endphp
                        <div x-show="tab === @js($reviewTab)" x-cloak class="mt-4">
                            <div class="flex flex-wrap items-center gap-3"><p class="text-sm font-semibold text-slate-700">Active Section: <strong class="text-blue-900">{{ $sectionName }}</strong></p><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $sectionReview?->status === 'pending' ? 'bg-amber-100 text-amber-800' : ($sectionReview?->status === 'approved' ? 'bg-green-50 text-green-700' : ($sectionReview?->status === 'rejected' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-600')) }}">{{ $sectionReview?->status === 'pending' ? 'To Review' : ($sectionReview?->status === 'rejected' ? 'Returned' : ($sectionReview ? ucfirst($sectionReview->status) : 'No updates awaiting review')) }}</span></div>
                            @if($sectionReview?->status === 'pending')
                                <div data-pds-changed-fields class="mt-4 border-l-4 border-rose-300 bg-rose-50/70 px-4 py-3"><h4 class="text-xs font-bold uppercase tracking-wider text-rose-800">Changed fields</h4>
                                    @if(count($changedLabels))<ul class="mt-2 flex flex-wrap gap-2">@foreach($changedLabels as $changedLabel)<li class="rounded-full border border-rose-100 bg-white px-3 py-1 text-xs font-semibold text-rose-700">{{ $changedLabel }}</li>@endforeach</ul>@else<p class="mt-2 text-xs text-slate-500">No specific changed fields are pending for this section.</p>@endif
                                </div>
                                <form method="POST" action="{{ route('pds-reviews.store', $employee) }}" class="mt-4 flex flex-wrap justify-end gap-3">
                                    @csrf
                                    <input type="hidden" name="year" value="{{ $selectedYear }}"><input type="hidden" name="section_name" value="{{ $sectionName }}">
                                    <textarea hidden data-review-remarks name="remarks" maxlength="2000"></textarea>
                                    <button type="submit" name="status" value="rejected" data-review-action="return" class="inline-flex items-center gap-2 rounded-lg border border-red-300 bg-white px-5 py-2.5 text-sm font-bold text-red-600 hover:bg-red-50"><i class="fa-solid fa-arrow-rotate-left" aria-hidden="true"></i>Return</button>
                                    <button type="submit" name="status" value="approved" data-review-action="approve" data-approval-question="Approve this PDS section?" data-approval-label="Approve" class="rounded-lg bg-blue-900 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800">Approve</button>
                                </form>
                            @elseif($sectionReview)
                                <p class="mt-3 text-xs text-slate-500">Review completed.</p>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif
            <x-pds-hr-remarks :reviews="$employee->pdsSectionReviews" />

            {{-- PDS Remarks History Modal --}}
            <div x-show="historyModalOpen" x-cloak @keydown.escape.window="historyModalOpen = false" class="fixed inset-0 z-[100000] flex items-center justify-center p-4 print:hidden" role="dialog" aria-modal="true" aria-labelledby="pds-history-modal-title">
                <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" @click="historyModalOpen = false"></div>
                <div class="relative z-10 flex max-h-[88vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                    <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-6 py-4">
                        <div class="flex items-center gap-2.5">
                            <i class="fa-solid fa-clock-rotate-left text-blue-900" aria-hidden="true"></i>
                            <h3 id="pds-history-modal-title" class="text-sm font-black uppercase tracking-widest text-slate-800">PDS Remarks History</h3>
                            <span class="rounded-full bg-slate-200/80 px-2.5 py-0.5 text-[11px] font-bold text-slate-700">{{ ($pdsRemarkHistory ?? collect())->count() }}</span>
                        </div>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto p-6">
                        <x-document-remarks-history :histories="$pdsRemarkHistory ?? collect()" title="PDS Remarks History" :embedded="true" />
                    </div>
                    <div class="flex items-center justify-end border-t border-slate-100 bg-slate-50 px-6 py-3">
                        <button type="button" @click="historyModalOpen = false" class="rounded-lg border border-slate-300 bg-white px-5 py-2 text-xs font-bold uppercase tracking-wider text-slate-700 hover:bg-slate-100">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .animate-fade-in { animation: fadeIn 0.4s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .pds-line-page .pds-form-body {
            color: #334155;
            font-family: Arial, Helvetica, sans-serif;
        }
        .pds-field-table {
            display: grid;
            column-gap: 0.875rem;
            row-gap: 1.25rem;
            align-items: end;
        }
        .pds-field-table-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .pds-field-table-4 {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        @media (max-width: 1023px) {
            .pds-field-table-4 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 767px) {
            .pds-field-table-3,
            .pds-field-table-4 {
                grid-template-columns: 1fr;
            }
        }
        .pds-line-page .pds-form-body label span,
        .pds-line-page .pds-form-body .text-gray-500,
        .pds-line-page .pds-form-body .text-gray-400 {
            color: #94a3b8 !important;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0;
        }
        .pds-line-page .pds-form-body label span.text-red-500,
        .pds-line-page .pds-form-body .text-red-500 {
            color: #ef4444 !important;
            font-weight: 700 !important;
        }
        .pds-line-page .pds-form-body input:not([type="radio"]):not([type="checkbox"]):not([type="file"]),
        .pds-line-page .pds-form-body select,
        .pds-line-page .pds-form-body textarea {
    border: 1px solid transparent !important;
    border-bottom: 1px dashed #94a3b8 !important;
    border-radius: 6px !important;
    background: #eef2ff !important;
    box-shadow: none !important;
    padding: 0.375rem 0.5rem !important;
    font-size: 0.8125rem !important;
    line-height: 1.125rem !important;
    font-weight: 500 !important;
            color: #475569 !important;
        }
        #pds-data-fields fieldset {
            min-width: 0 !important;
            max-width: 100% !important;
        }
        #pds-data-fields input:not([type="radio"]):not([type="checkbox"]):not([type="file"]):not([type="hidden"]),
        #pds-data-fields select {
            box-sizing: border-box !important;
            height: 2.25rem !important;
            min-height: 2.25rem !important;
            min-width: 0 !important;
        }
        #pds-data-fields label,
        #pds-data-fields label span,
        #pds-data-fields th {
            font-size: 10px !important;
            line-height: 1.35 !important;
            letter-spacing: 0 !important;
        }
        #pds-data-fields th {
            padding: 0.5rem !important;
        }
        #pds-data-fields .pds-work-table input,
        #pds-data-fields .pds-work-table select {
            font-size: 12px !important;
            padding-left: 0.375rem !important;
            padding-right: 0.375rem !important;
        }
        #pds-data-fields .pds-work-table select {
            padding-right: 1.25rem !important;
            background-position: right 0.25rem center !important;
        }
        .pds-line-page .pds-form-body .address-combobox {
            width: 100% !important;
        }
        .pds-line-page .pds-form-body select {
            appearance: none !important;
            -webkit-appearance: none !important;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
            background-position: right 0.5rem center !important;
            background-repeat: no-repeat !important;
            background-size: 1.125rem 1.125rem !important;
            padding-right: 2rem !important;
            cursor: pointer;
        }
        .pds-line-page .pds-form-body input:focus,
        .pds-line-page .pds-form-body select:focus,
        .pds-line-page .pds-form-body textarea:focus {
            border-bottom-color: #2b428f !important;
            outline: 0 !important;
            box-shadow: none !important;
            --tw-ring-shadow: 0 0 #0000 !important;
        }
        @foreach($pdsReviewChangedInputNames as $inputName)
        #pds-data-fields [name="{{ $inputName }}"] {
            border: 1px solid #dc2626 !important;
        }
        @endforeach
        #pds-data-fields .pds-repeat-table th:last-child,
        #pds-data-fields .pds-repeat-table td:last-child {
            width: 28px !important;
            padding: 0.25rem !important;
            text-align: center;
        }
        #pds-data-fields .pds-repeat-table select {
            padding-right: 1.5rem !important;
            background-position: right 0.25rem center !important;
        }
        #pds-data-fields .pds-repeat-table td {
            vertical-align: top;
        }
        .pds-line-page .pds-form-body table {
            border-collapse: collapse;
        }
        .pds-line-page .pds-form-body th,
        .pds-line-page .pds-form-body td {
            border-color: #e2e8f0 !important;
        }
        .pds-line-page .pds-section-heading {
            border: 0 !important;
            border-bottom: 2px solid #2b428f !important;
            background: transparent !important;
            padding: 0 0 0.5rem 0 !important;
            margin-bottom: 1.5rem !important;
        }
        .pds-line-page .pds-section-heading h3 {
            color: #0f172a !important;
            font-size: 13px !important;
            line-height: 1.4 !important;
            font-weight: 700 !important;
            letter-spacing: 0.03em;
        }
        @media print {
            body { background: #fff !important; }
            .pds-line-page { padding: 0 !important; background: #fff !important; }
            .pds-paper { box-shadow: none !important; border: 0 !important; }
            .pds-form-body { padding: 0.25in !important; }
        }

        #pds-data-fields fieldset:disabled input:not([type="hidden"]):not([type="file"]):not([type="radio"]):not([type="checkbox"]),
        #pds-data-fields fieldset:disabled select,
        #pds-data-fields fieldset:disabled textarea,
        #pds-data-fields [data-pds-na-disabled] {
            background: #f2f4ff !important; color: #94a3b8 !important; -webkit-text-fill-color: #94a3b8 !important;
            border-bottom: 1px dashed #cbd5e1 !important; cursor: not-allowed !important; opacity: 1 !important;
        }
        #pds-data-fields .pds-na-choice input { width:11px !important; height:11px !important; min-height:0 !important; padding:0 !important; }
        #pds-data-fields input[x-money] { padding-left: 1.65rem !important; }
    </style>
</x-app-layout>

<x-rejection-dialog />

<x-approval-confirmation />
