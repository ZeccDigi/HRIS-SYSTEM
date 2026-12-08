<x-app-layout>
    <x-slot name="title">Manage Core Time</x-slot>

    @php
        $weekdays = ['monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu', 'friday' => 'Fri'];
        $formatCoreSlot = function ($value) {
            if (! filled($value)) {
                return '—';
            }
            try {
                return \Carbon\Carbon::parse($value)->format('h:i A');
            } catch (\Throwable) {
                return (string) $value;
            }
        };
        $buildScheduleRows = function (?array $schedule) use ($weekdays, $formatCoreSlot) {
            if (empty($schedule)) {
                return [];
            }
            $rows = [];
            foreach ($weekdays as $key => $label) {
                $rows[] = [
                    'day' => $label,
                    'am_in' => $formatCoreSlot(data_get($schedule, $key.'.am_start')),
                    'am_out' => $formatCoreSlot(data_get($schedule, $key.'.am_end')),
                    'pm_in' => $formatCoreSlot(data_get($schedule, $key.'.pm_start')),
                    'pm_out' => $formatCoreSlot(data_get($schedule, $key.'.pm_end')),
                ];
            }
            return $rows;
        };

        $coreTimeModalRecords = $requests->getCollection()->mapWithKeys(function ($record) use ($buildScheduleRows) {
            $emp = $record->employee;
            $approvedSchedule = is_array($emp?->core_time_schedule) ? $emp->core_time_schedule : [];
            $approvedRows = $buildScheduleRows($approvedSchedule);
            $requestedRows = $buildScheduleRows(is_array($record->core_time_schedule) ? $record->core_time_schedule : []);

            return [
                $record->id => [
                    'id' => $record->id,
                    'employee_name' => trim(($emp?->firstname ?? '').' '.($emp?->lastname ?? '')),
                    'division' => $emp?->division ?: '—',
                    'position' => $emp?->position ?: '—',
                    'submitted_at' => $record->created_at?->timezone('Asia/Manila')->format('M d, Y h:i A') ?? '—',
                    'status' => $record->status,
                    'status_label' => $record->status === 'pending' ? 'To Review' : ucfirst((string) $record->status),
                    'schedule_state' => $record->schedule_state,
                    'reason' => $record->reason ?: '—',
                    'remarks' => $record->remarks ?: '',
                    'reviewer_name' => $record->reviewer?->display_name ?? 'HR',
                    'reviewed_at' => $record->reviewed_at?->timezone('Asia/Manila')->format('M d, Y h:i A') ?? '',
                    'review_url' => route('hr.core-time.review', $record),
                    'requested' => [
                        'period' => ($record->core_time_start_date?->format('M d, Y') ?? '—').' to '.($record->core_time_end_date?->format('M d, Y') ?? '—'),
                        'rows' => $requestedRows,
                    ],
                    'approved' => $approvedRows !== [] ? [
                        'period' => ($emp?->core_time_start_date?->format('M d, Y') ?? 'No start date').' to '.($emp?->core_time_end_date?->format('M d, Y') ?? 'No end date'),
                        'rows' => $approvedRows,
                    ] : null,
                ],
            ];
        })->all();
    @endphp

    <div class="space-y-4 px-1 py-3 sm:px-2 lg:px-3"
         x-data="{
             modalOpen: false,
             activeRecord: null,
             rejectMode: false,
             rejectRemarks: '',
             records: @js($coreTimeModalRecords),
             openModal(id) {
                 this.activeRecord = this.records[id] || null;
                 this.rejectMode = false;
                 this.rejectRemarks = '';
                 this.modalOpen = !!this.activeRecord;
             },
             closeModal() {
                 this.modalOpen = false;
                 this.rejectMode = false;
                 this.rejectRemarks = '';
             }
         }"
         @keydown.escape.window="closeModal()">
        @if(session('success'))<p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</p>@endif
        <div class="mb-4 flex items-center justify-end gap-2">
            <label for="core-time-year" class="text-sm font-semibold text-gray-700">Year</label>
            <select id="core-time-year" name="year" form="core-time-filters" onchange="this.form.requestSubmit()" class="h-10 w-28 rounded-lg border-gray-300 bg-white pl-4 pr-10 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @foreach($yearOptions as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach
            </select>
        </div>
        <div class="mb-6 border-b border-gray-200">
            <nav class="-mb-px flex gap-8 overflow-x-auto" aria-label="Core time status">
                @foreach(['pending' => 'Pending Core Time', 'all' => 'All Core Time'] as $key => $label)
                    <a href="{{ route('hr.core-time.index', ['status' => $key, 'year' => $year, 'month' => $month, 'search' => $search, 'per_page' => $perPage]) }}" class="whitespace-nowrap border-b-2 px-1 py-4 text-sm font-bold uppercase tracking-widest transition-colors duration-200 {{ $status === $key ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <form id="core-time-filters" method="GET" class="mb-4 flex min-w-0 flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <input type="search"
                   name="search"
                   value="{{ $search }}"
                   @input.debounce.400ms="$el.form.requestSubmit()"
                   aria-label="Search employees or divisions"
                   placeholder="Search employee or division..."
                   class="h-9 min-w-[200px] flex-1 rounded-lg border-gray-300 text-sm shadow-sm">
            <select name="filter_status" aria-label="Filter by status" onchange="this.form.requestSubmit()" class="h-9 w-40 shrink-0 rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">{{ __('All Statuses') }}</option>
                <option value="pending" @selected($filterStatus === 'pending')>{{ __('To Review') }}</option>
                <option value="approved" @selected($filterStatus === 'approved')>{{ __('Approved') }}</option>
                <option value="rejected" @selected($filterStatus === 'rejected')>{{ __('Rejected') }}</option>
            </select>
            <select name="month" aria-label="Filter by month" onchange="this.form.requestSubmit()" class="h-9 w-40 shrink-0 rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">{{ __('All Months') }}</option>
                @foreach(range(1, 12) as $m)
                    <option value="{{ $m }}" @selected((string) $month === (string) $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
                @endforeach
            </select>
            <a href="{{ route('hr.core-time.index', ['status' => $status, 'year' => $year, 'per_page' => $perPage]) }}" class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-xs font-bold uppercase tracking-wider text-gray-700 hover:bg-gray-50">{{ __('Reset') }}</a>
        </form>
        <section class="overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-sm">
            <div class="w-full min-w-0 overflow-x-auto">
                <table class="w-full table-fixed divide-y divide-slate-200 text-left">
                    <colgroup>
                        <col class="w-[14%]">
                        <col class="w-[20%]">
                        <col class="w-[17%]">
                        <col class="w-[24%]">
                        <col class="w-[16%]">
                        <col class="w-[9%]">
                    </colgroup>
                    <thead class="border-b border-slate-300 bg-slate-50 [&_th]:bg-slate-50">
                        <tr>
                            @foreach(['Date Submitted', 'Employee', 'Division', 'Effective Period', 'Status', 'Action'] as $heading)
                                <th scope="col" class="px-2 py-3 {{ in_array($heading, ['Date Submitted', 'Division'], true) ? 'text-left' : 'text-center' }} text-[10px] font-black uppercase leading-4 tracking-wider text-gray-500" @if(in_array($heading, ['Date Submitted', 'Division'], true)) style="text-align: left;" @endif>{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($requests as $record)
                            <tr class="transition-colors hover:bg-slate-50">
                                <td class="whitespace-nowrap px-2 py-2.5 text-left text-slate-600" style="font-size:13px;line-height:1.35">{{ $record->created_at->timezone('Asia/Manila')->format('M d, Y') }}</td>
                                <td class="break-words px-2 py-2.5 text-center font-semibold text-slate-800" style="font-size:13px;line-height:1.35">{{ $record->employee?->firstname }} {{ $record->employee?->lastname }}</td>
                                <td class="break-words px-2 py-2.5 text-left text-slate-600" style="font-size:13px;line-height:1.35">{{ $record->employee?->division ?: '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-2.5 text-center text-slate-600" style="font-size:13px;line-height:1.35">{{ $record->core_time_start_date->format('M d, Y') }} to {{ $record->core_time_end_date->format('M d, Y') }}</td>
                                <td class="px-2 py-2.5 text-center">
                                    <span class="inline-flex whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-bold uppercase {{ $record->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($record->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ $record->status === 'pending' ? 'To Review' : ucfirst($record->status) }}</span>
                                    @if($record->schedule_state)<span class="mt-1 block text-[10px] font-semibold {{ $record->schedule_state === 'Active' ? 'text-emerald-700' : 'text-slate-500' }}">{{ $record->schedule_state }}</span>@endif
                                </td>
                                <td class="px-2 py-2.5 text-center">
                                    <button type="button"
                                            @click="openModal({{ $record->id }})"
                                            title="View core-time request"
                                            aria-label="View core-time request for {{ $record->employee?->firstname }} {{ $record->employee?->lastname }}"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                        <i class="fa-solid fa-eye text-sm" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">{{ $status === 'all' ? 'No core-time requests.' : 'No core-time requests to review.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.table-pagination', [
                'paginator' => $requests,
                'label' => __('core-time requests'),
                'perPageOptions' => [5, 10, 20, 50],
                'perPageSelectId' => 'core_time_requests_per_page',
                'perPage' => $perPage,
            ])
        </section>

        {{-- Core-Time Details Modal --}}
        <div x-show="modalOpen"
             x-cloak
             x-transition.opacity
             class="fixed inset-0 z-[100000] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-label="Core-time request details">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" @click="closeModal()"></div>

            <div class="relative z-10 flex max-h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
                 x-show="activeRecord">
                {{-- Header --}}
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <div class="min-w-0">
                        <p class="text-[10px] font-black uppercase tracking-widest text-indigo-600">{{ __('Core-Time Request') }}</p>
                        <h3 class="mt-0.5 truncate text-lg font-black text-slate-900" x-text="activeRecord?.employee_name"></h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            <span x-text="activeRecord?.division"></span>
                            <span> · </span>
                            <span x-text="activeRecord?.position"></span>
                            <span> · Submitted </span>
                            <span x-text="activeRecord?.submitted_at"></span>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold uppercase"
                              :class="activeRecord?.status === 'approved' ? 'bg-emerald-50 text-emerald-700' : (activeRecord?.status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700')"
                              x-text="activeRecord?.status_label"></span>
                        <span x-show="activeRecord?.schedule_state"
                              class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600"
                              x-text="activeRecord?.schedule_state"></span>
                        <button type="button" @click="closeModal()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-200 hover:text-slate-600" aria-label="Close modal">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Body --}}
                <div class="flex-1 space-y-4 overflow-y-auto p-5">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        {{-- Requested Schedule --}}
                        <div class="rounded-xl border border-indigo-200 bg-indigo-50/30 p-3.5">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h4 class="text-xs font-black uppercase tracking-wider text-indigo-800">{{ __('Requested Schedule') }}</h4>
                                <span class="text-[11px] font-semibold text-slate-600" x-text="activeRecord?.requested?.period"></span>
                            </div>
                            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                        <tr>
                                            <th class="px-2.5 py-2">Day</th>
                                            <th class="px-2 py-2">AM In</th>
                                            <th class="px-2 py-2">AM Out</th>
                                            <th class="px-2 py-2">PM In</th>
                                            <th class="px-2 py-2">PM Out</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <template x-for="row in (activeRecord?.requested?.rows || [])" :key="row.day">
                                            <tr>
                                                <td class="px-2.5 py-1.5 font-semibold text-slate-800" x-text="row.day"></td>
                                                <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.am_in"></td>
                                                <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.am_out"></td>
                                                <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.pm_in"></td>
                                                <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.pm_out"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Current Approved Schedule --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h4 class="text-xs font-black uppercase tracking-wider text-slate-700">{{ __('Current Approved Schedule') }}</h4>
                                <span class="text-[11px] font-semibold text-slate-500" x-text="activeRecord?.approved?.period || '—'"></span>
                            </div>
                            <template x-if="activeRecord?.approved">
                                <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                            <tr>
                                                <th class="px-2.5 py-2">Day</th>
                                                <th class="px-2 py-2">AM In</th>
                                                <th class="px-2 py-2">AM Out</th>
                                                <th class="px-2 py-2">PM In</th>
                                                <th class="px-2 py-2">PM Out</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <template x-for="row in activeRecord.approved.rows" :key="row.day">
                                                <tr>
                                                    <td class="px-2.5 py-1.5 font-semibold text-slate-800" x-text="row.day"></td>
                                                    <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.am_in"></td>
                                                    <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.am_out"></td>
                                                    <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.pm_in"></td>
                                                    <td class="whitespace-nowrap px-2 py-1.5 text-slate-600" x-text="row.pm_out"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                            <template x-if="!activeRecord?.approved">
                                <div class="flex h-36 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white px-4 text-center text-xs text-slate-500">
                                    {{ __('No approved core-time schedule assigned yet.') }}
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Employee Note & Approver Remarks --}}
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div class="rounded-xl border border-slate-200 bg-white p-3.5">
                            <p class="text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Employee Note') }}</p>
                            <p class="mt-1 whitespace-pre-wrap text-xs text-slate-700" x-text="activeRecord?.reason || '—'"></p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3.5" x-show="activeRecord?.reviewed_at && activeRecord?.remarks">
                            <p class="text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Approver Remarks') }}</p>
                            <p class="mt-1 whitespace-pre-wrap text-xs text-slate-700" x-text="activeRecord?.remarks"></p>
                            <p class="mt-1.5 text-[11px] text-slate-400" x-text="(activeRecord?.reviewer_name || 'HR') + ' · ' + (activeRecord?.reviewed_at || '')"></p>
                        </div>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="border-t border-slate-200 bg-slate-50 px-5 py-3.5">
                    <template x-if="activeRecord?.status === 'pending'">
                        <form method="POST" :action="activeRecord.review_url" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="from_manage" value="1">
                            <input type="hidden" name="return_status" value="{{ $status }}">

                            <div x-show="rejectMode" x-cloak>
                                <label for="modal_reject_remarks" class="mb-1 block text-xs font-bold text-red-700">{{ __('Reason for Rejection') }}</label>
                                <textarea id="modal_reject_remarks" name="remarks" x-model="rejectRemarks" :required="rejectMode" rows="2" maxlength="2000" placeholder="{{ __('Enter reason for rejecting this core-time request...') }}" class="w-full rounded-lg border-red-300 text-xs focus:border-red-500 focus:ring-red-500"></textarea>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <button type="button" @click="closeModal()" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-bold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                                    {{ __('Close') }}
                                </button>
                                <div class="flex flex-wrap items-center gap-2">
                                    <template x-if="!rejectMode">
                                        <button type="button" @click="rejectMode = true" class="rounded-lg border border-red-300 bg-white px-4 py-2 text-xs font-bold uppercase tracking-wider text-red-600 hover:bg-red-50">
                                            {{ __('Reject') }}
                                        </button>
                                    </template>
                                    <template x-if="rejectMode">
                                        <button type="submit" name="status" value="rejected" class="rounded-lg bg-red-600 px-4 py-2 text-xs font-bold uppercase tracking-wider text-white hover:bg-red-700">
                                            {{ __('Confirm Reject') }}
                                        </button>
                                    </template>
                                    <button type="submit" name="status" value="approved" class="rounded-lg bg-[#0038a8] px-5 py-2 text-xs font-bold uppercase tracking-wider text-white hover:bg-[#002f8f]">
                                        {{ __('Approve') }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </template>
                    <template x-if="activeRecord?.status !== 'pending'">
                        <div class="flex justify-start">
                            <button type="button" @click="closeModal()" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-bold uppercase tracking-wider text-slate-700 hover:bg-slate-100">
                                {{ __('Close') }}
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
