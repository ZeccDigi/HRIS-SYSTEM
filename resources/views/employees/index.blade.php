<x-app-layout>
    <x-slot name="title">{{ __('Manage Employees') }}</x-slot>

    @php
        $initialEmployeeTab = in_array(request('tab'), ['employees', 'archived', 'retirement'], true)
            ? request('tab')
            : (request()->has('retirement_page') || request()->has('retirement_per_page') ? 'retirement' : 'employees');
        $roleLabels = [
            'employee' => 'Employee',
            'hrstaff' => 'HR Admin',
            'recordofficer' => 'Record Officer',
            'chief' => 'Chief',
            'regionaldirector' => 'Regional Director',
            'admin' => 'Admin',
        ];
        $formatRole = fn ($role) => $roleLabels[strtolower((string) $role)] ?? 'Unassigned';
    @endphp

    <div class="px-1 py-3 sm:px-2 lg:px-3" x-data="{ tab: @js($initialEmployeeTab), archiveConfirmOpen: false, archiveAction: '', archiveEmployeeName: '', sortMenuOpen: false }">
        <div class="mx-auto w-full min-w-0">
            @if(session('success'))
                <div role="status" class="mb-2 rounded-lg border-l-4 border-green-500 bg-green-50 px-3 py-2 text-sm leading-snug text-green-800">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div role="alert" class="mb-2 rounded-lg border-l-4 border-red-500 bg-red-50 px-3 py-2 text-sm leading-snug text-red-700">
                    {{ session('error') }}
                </div>
            @endif
            @if(session('account_credentials'))
                @php($credentials = session('account_credentials'))
                <div class="mb-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <div class="text-xs font-bold uppercase tracking-wide text-amber-800">{{ __('Temporary Account Details') }}</div>
                    <p class="mt-1 text-xs leading-snug text-amber-700">{{ __('Share only with the employee if the email was not received. Shown once after account creation.') }}</p>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <div>
                            <span class="block text-[11px] font-black uppercase tracking-widest text-amber-700">{{ __('HRIS Username') }}</span>
                            <span class="break-all font-semibold">{{ $credentials['hris_username'] ?? '' }}</span>
                        </div>
                        <div>
                            <span class="block text-[11px] font-black uppercase tracking-widest text-amber-700">{{ __('Recovery / OTP Email') }}</span>
                            <span class="break-all font-semibold">{{ $credentials['recovery_email'] ?? '' }}</span>
                        </div>
                        <div>
                            <span class="block text-[11px] font-black uppercase tracking-widest text-amber-700">{{ __('Temporary Password') }}</span>
                            <span class="break-all font-mono font-semibold">{{ $credentials['temporary_password'] ?? '' }}</span>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Header Actions -->
            <div class="mb-3 flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-full overflow-x-auto">
                <div class="inline-flex rounded-xl bg-white border border-gray-100 shadow-sm p-1">
                    <button type="button"
                            class="px-4 py-2 text-sm font-semibold rounded-lg transition"
                            :class="tab === 'employees' ? 'bg-indigo-100 text-indigo-700' : 'text-gray-500 hover:text-gray-700'"
                            @click="tab = 'employees'">
                        Employees Records
                    </button>
                    <button type="button"
                            class="px-4 py-2 text-sm font-semibold rounded-lg transition"
                            :class="tab === 'archived' ? 'bg-slate-200 text-slate-800' : 'text-gray-500 hover:text-gray-700'"
                            @click="tab = 'archived'">
                        Archived Employees ({{ $archivedEmployees->total() }})
                    </button>
                    <button type="button"
                            class="px-4 py-2 text-sm font-semibold rounded-lg transition"
                            :class="tab === 'retirement' ? 'bg-indigo-100 text-indigo-700' : 'text-gray-500 hover:text-gray-700'"
                            @click="tab = 'retirement'">
                        Retirement Records ({{ $retirementRecords->total() }})
                    </button>
                </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <div class="relative">
                        <select id="employee_year" form="employeeFilterForm" name="year" aria-label="Year" class="block h-9 w-28 rounded-lg border-slate-300 bg-white pl-3 pr-8 py-1 text-sm font-normal text-slate-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="0" @selected($year === 0)>{{ __('Years') }}</option>
                            @foreach($employeeYears as $yearOption)
                                <option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>
                            @endforeach
                        </select>
                    </div>
                    <a href="{{ route('employees.create') }}"
                       class="inline-flex h-9 items-center justify-center rounded-xl bg-indigo-600 px-4 text-xs font-black uppercase tracking-widest text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                        <svg class="mr-1.5 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('Add Employee') }}
                    </a>
                </div>
            </div>

            <form id="employeeFilterForm" method="GET" action="{{ route('employees.index') }}" data-filter-url="{{ route('employees.filter') }}" class="mb-4 flex min-w-0 flex-col gap-2 rounded-xl border border-gray-100 bg-gray-50/70 p-2 sm:flex-row sm:items-center" x-show="tab === 'employees'" x-cloak>
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <div class="relative min-w-0 sm:flex-1">
                            <label for="search" class="sr-only">{{ __('Search employee') }}</label>
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M21 21l-4.35-4.35M10.75 18.5a7.75 7.75 0 100-15.5 7.75 7.75 0 000 15.5z" />
                                </svg>
                            </span>
                            <input id="search" name="search" type="search" value="{{ $search }}" placeholder="{{ __('Search employee...') }}" class="block h-9 w-full rounded-lg border-gray-300 pl-10 pr-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" data-autofilter />
                        </div>
                        <div class="sm:w-56 sm:shrink-0">
                            <label for="division" class="sr-only">{{ __('Division') }}</label>
                            <select id="division" name="division" class="block h-9 w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">{{ __('All Divisions') }}</option>
                                @foreach($divisionOptions as $divisionOption)
                                    <option value="{{ $divisionOption }}" {{ $division === $divisionOption ? 'selected' : '' }}>{{ $divisionOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:w-44 sm:shrink-0">
                            <label for="employment_status" class="sr-only">{{ __('Employment status') }}</label>
                            <select id="employment_status" name="employment_status" class="block h-9 w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">{{ __('All Statuses') }}</option>
                                @foreach(['Regular', 'Contract of Service', 'Job Order'] as $statusOption)
                                    <option value="{{ $statusOption }}" @selected($employmentStatus === $statusOption)>{{ $statusOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <input id="sort" name="sort" type="hidden" value="{{ $sort }}">
                        <div class="relative shrink-0" @click.outside="sortMenuOpen = false">
                            <button type="button" @click="sortMenuOpen = !sortMenuOpen" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-300 bg-white text-slate-600 transition hover:bg-slate-100" title="{{ __('Sort employees') }}" aria-label="{{ __('Sort employees') }}">
                                <i class="fa-solid fa-arrow-down-a-z text-sm" aria-hidden="true"></i>
                            </button>
                            <div x-show="sortMenuOpen" x-cloak class="absolute right-0 z-30 mt-1 w-40 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 text-xs shadow-lg">
                                @foreach(['name_asc' => 'Name A–Z', 'name_desc' => 'Name Z–A', 'division_asc' => 'Division', 'newest' => 'Newest'] as $sortValue => $sortLabel)
                                    <button type="button" data-employee-sort="{{ $sortValue }}" @click="sortMenuOpen = false" class="block w-full px-3 py-2 text-left {{ $sort === $sortValue ? 'bg-indigo-50 font-bold text-indigo-700' : 'text-slate-600 hover:bg-slate-50' }}">{{ __($sortLabel) }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex items-center gap-2 sm:shrink-0">
                            <button type="button" id="employeeFilterReset" class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-xs font-bold uppercase tracking-wider text-gray-700 transition hover:bg-gray-50">
                                {{ __('Reset') }}
                            </button>
                        </div>
            </form>

            <div class="w-full max-w-full min-w-0" x-show="tab === 'employees'" x-cloak>
                <div class="min-w-0 text-gray-900">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto overscroll-x-contain rounded-xl border border-gray-200 bg-white">
                        <table class="min-w-full w-full divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Employee') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('RFID') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Division') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Role') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Status') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Year') }}</th>
                                    <th class="whitespace-nowrap px-1.5 py-2 text-center text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="employeeTableBody" class="bg-white divide-y divide-gray-200">
                                @include('employees.partials.rows', ['employees' => $employees])
                            </tbody>
                        </table>
                    </div>
                    <div id="employeeTablePagination">
                        @include('partials.table-pagination', [
                            'paginator' => $employees,
                            'label' => __('employees'),
                            'perPageOptions' => [5, 10, 20, 50],
                            'perPageSelectId' => 'employees_per_page',
                        ])
                    </div>
                </div>
            </div>

            <div class="w-full max-w-full min-w-0 overflow-hidden bg-white shadow-sm sm:rounded-lg border border-gray-100" x-show="tab === 'archived'" x-cloak>
                <div class="min-w-0 p-6 text-gray-900">
                    <div class="flex items-center gap-3 mb-6">
                        <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center">
                            <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M6 7v12a2 2 0 002 2h8a2 2 0 002-2V7M10 11h4" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">{{ __('Archived Employees') }}</h2>
                            <p class="text-xs text-gray-400">{{ __('Archived records are hidden from active lists and linked login accounts are disabled.') }}</p>
                        </div>
                    </div>

                    <div class="w-full max-w-full min-w-0 overflow-x-auto">
                        <table class="min-w-full w-full table-fixed divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="w-[26%] px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Employees Name') }}</th>
                                    <th class="w-[15%] px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Position') }}</th>
                                    <th class="w-[15%] px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Employment Status') }}</th>
                                    <th class="w-[18%] px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Linked Account') }}</th>
                                    <th class="w-[14%] px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Archived Date') }}</th>
                                    <th class="w-[12%] px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse($archivedEmployees as $employee)
                                    <tr class="hover:bg-gray-50 transition-colors duration-200">
                                        <td class="px-4 py-4">
                                            <div class="truncate text-sm font-medium text-gray-900">{{ $employee->lastname }}, {{ $employee->firstname }} {{ $employee->middlename ?? '-' }}</div>
                                            <div class="truncate text-xs text-gray-400">{{ $employee->notification_email ?? __('No recovery email') }}</div>
                                        </td>
                                        <td class="px-4 py-4">
                                            <span class="max-w-full truncate px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-slate-100 text-slate-800">
                                                {{ $employee->position ?? '-' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-4">
                                            <span class="max-w-full truncate px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-700">
                                                {{ $employee->employment_status ?? '-' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-500">
                                            @if($employee->user)
                                                <div class="flex min-w-0 flex-col">
                                                    <span class="truncate">{{ $employee->user->email }}</span>
                                                    <span class="mt-1 w-fit px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-[10px] font-bold uppercase">{{ __('Login Disabled') }}</span>
                                                </div>
                                            @else
                                                <span class="text-gray-400 italic text-xs">{{ __('Not linked') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-500">
                                            {{ $employee->deleted_at?->format('M d, Y h:i A') ?? '-' }}
                                        </td>
                                        <td class="px-4 py-4 text-center text-sm font-medium">
                                            <div class="flex items-center justify-center gap-1.5">
                                            <form action="{{ route('employees.restore', $employee->id) }}" method="POST" class="inline-block" onsubmit="return confirm('{{ __('Restore this employee and re-enable linked login access?') }}')">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-full text-emerald-700 transition-colors duration-200 hover:bg-emerald-50 hover:text-emerald-900"
                                                    title="{{ __('Restore') }}"
                                                    aria-label="{{ __('Restore') }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg"
                                                        class="h-5 w-5"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        stroke="currentColor"
                                                        stroke-width="2.2"
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round">
                                                        <path d="M4.5 9A8 8 0 1 1 4 14" />
                                                        <path d="M4.5 4.5V9H9" />
                                                    </svg>
                                                    <span class="sr-only">{{ __('Restore') }}</span>
                                                </button>
                                            </form>
                                            @if(auth()->user()?->hasRole('admin'))
                                                <form action="{{ route('employees.force-delete', $employee->id) }}" method="POST" class="inline-block" onsubmit="return confirm('{{ __('Permanently delete this employee record and linked login account? This cannot be undone.') }}')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-red-700 transition-colors duration-200 hover:bg-red-50 hover:text-red-900" title="{{ __('Delete Permanently') }}" aria-label="{{ __('Delete Permanently') }}">
                                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M3.75 7.5h16.5M9.75 11.25v5.5M14.25 11.25v5.5M6.75 7.5l.75 12A1.75 1.75 0 009.25 21h5.5a1.75 1.75 0 001.75-1.5l.75-12M9 7.5V5.25A1.25 1.25 0 0110.25 4h3.5A1.25 1.25 0 0115 5.25V7.5" />
                                                        </svg>
                                                        <span class="sr-only">{{ __('Delete Permanently') }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-10 text-center text-gray-500">
                                            <div class="flex flex-col items-center">
                                                <svg class="w-12 h-12 text-gray-200 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M6 7v12a2 2 0 002 2h8a2 2 0 002-2V7M10 11h4" />
                                                </svg>
                                                <p class="text-lg font-medium">{{ __('No archived employees') }}</p>
                                                <p class="text-sm mt-1 text-gray-400">{{ __('Archived employee records will appear here for recovery.') }}</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @include('partials.table-pagination', [
                        'paginator' => $archivedEmployees,
                        'label' => __('archived employees'),
                        'perPageOptions' => [5, 10, 20, 50],
                        'perPageSelectId' => 'archived_employees_per_page',
                        'perPageParam' => 'archive_per_page',
                        'perPage' => $archivePerPage,
                    ])
                </div>
            </div>

            {{-- Retirement Records Tab --}}
            <div class="w-full max-w-full min-w-0 space-y-4" x-show="tab === 'retirement'" x-cloak>
                @if(! $retirementTableReady)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-800">
                        {{ __('Run php artisan migrate to enable Retirement Records.') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('employees.retirements.store') }}" class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
                    @csrf
                    <div class="grid gap-2.5 md:grid-cols-12 md:items-end">
                        <div class="md:col-span-4">
                            <label for="retirement_employee_id" class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Employee') }}</label>
                            <select id="retirement_employee_id" name="employee_id" required class="h-9 w-full rounded-lg border-gray-300 text-xs font-semibold text-slate-700">
                                <option value="">{{ __('Select employee...') }}</option>
                                @foreach($retirementEmployeeOptions as $empOption)
                                    <option value="{{ $empOption->id }}">
                                        {{ $empOption->lastname }}, {{ $empOption->firstname }}{{ $empOption->division ? ' — '.$empOption->division : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="md:col-span-2">
                            <label for="retirement_type" class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Retirement Type') }}</label>
                            <select id="retirement_type" name="retirement_type" required class="h-9 w-full rounded-lg border-gray-300 text-xs font-semibold text-slate-700">
                                <option value="Compulsory (65)">{{ __('Compulsory (65)') }}</option>
                                <option value="Optional (60)">{{ __('Optional (60)') }}</option>
                                <option value="Disability">{{ __('Disability') }}</option>
                                <option value="Other">{{ __('Other') }}</option>
                            </select>
                        </div>

                        <div class="md:col-span-2">
                            <label for="retirement_date" class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Retirement Date') }}</label>
                            <input id="retirement_date" type="date" name="retirement_date" value="{{ now('Asia/Manila')->toDateString() }}" required class="h-9 w-full rounded-lg border-gray-300 text-xs text-slate-700">
                        </div>

                        <div class="md:col-span-2">
                            <label for="retirement_remarks" class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">{{ __('Remarks') }}</label>
                            <input id="retirement_remarks" type="text" name="remarks" maxlength="1000" placeholder="{{ __('Optional notes...') }}" class="h-9 w-full rounded-lg border-gray-300 text-xs text-slate-700">
                        </div>

                        <div class="md:col-span-2">
                            <button type="submit" {{ $retirementTableReady ? '' : 'disabled' }} class="inline-flex h-9 w-full items-center justify-center rounded-lg bg-[#0038a8] px-3 text-[11px] font-black uppercase tracking-wider text-white transition hover:bg-[#002f8f] disabled:cursor-not-allowed disabled:opacity-50">
                                {{ __('+ Record Retirement') }}
                            </button>
                        </div>
                    </div>
                </form>

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <div class="w-full max-w-full min-w-0 overflow-x-auto">
                        <table class="min-w-full w-full divide-y divide-gray-200">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Employee') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Division') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Position') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Retirement Type') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Retirement Date') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-center text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Age') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-center text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Years in Service') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-left text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Remarks') }}</th>
                                    <th class="whitespace-nowrap px-2 py-2.5 text-center text-[11px] font-black uppercase tracking-wider text-gray-500">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @forelse($retirementRecords as $retRecord)
                                    @php($retEmployee = $retRecord->employee)
                                    <tr class="transition-colors duration-200 hover:bg-gray-50">
                                        <td class="whitespace-nowrap px-2 py-2 text-[13px] font-semibold text-gray-900">
                                            {{ $retEmployee ? trim($retEmployee->lastname.', '.$retEmployee->firstname.' '.($retEmployee->middlename ?? '')) : 'Employee #'.$retRecord->employee_id }}
                                        </td>
                                        <td class="whitespace-nowrap px-2 py-2 text-[13px] text-gray-600">{{ $retEmployee?->division ?: '—' }}</td>
                                        <td class="whitespace-nowrap px-2 py-2 text-[13px] text-gray-600">{{ $retEmployee?->position ?: '—' }}</td>
                                        <td class="whitespace-nowrap px-2 py-2">
                                            <span class="inline-flex rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-bold text-indigo-700">{{ $retRecord->retirement_type }}</span>
                                        </td>
                                        <td class="whitespace-nowrap px-2 py-2 text-[13px] text-gray-700">{{ $retRecord->retirement_date?->format('M d, Y') ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-2 py-2 text-center text-[13px] text-gray-600">{{ $retRecord->age_at_retirement ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-2 py-2 text-center text-[13px] text-gray-600">{{ $retRecord->years_in_service ?? '—' }}</td>
                                        <td class="px-2 py-2 text-[13px] text-gray-500">{{ $retRecord->remarks ?: '—' }}</td>
                                        <td class="whitespace-nowrap px-2 py-2 text-center">
                                            <div class="inline-flex items-center gap-1">
                                                @if($retEmployee && ! $retEmployee->trashed())
                                                    <a href="{{ route('employees.show', $retEmployee) }}" class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-indigo-700 hover:bg-indigo-50" title="{{ __('View Employee') }}">
                                                        <i class="fa-solid fa-eye text-[13px]" aria-hidden="true"></i>
                                                    </a>
                                                @endif
                                                <form method="POST" action="{{ route('employees.retirements.destroy', $retRecord) }}" data-archive-question="Archive this retirement record?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-red-700 hover:bg-red-50" title="{{ __('Archive') }}">
                                                        <i class="fa-solid fa-box-archive text-[13px]" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="px-6 py-10 text-center text-xs text-gray-500">
                                            {{ __('No retirement records yet.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @include('partials.table-pagination', [
                        'paginator' => $retirementRecords,
                        'label' => __('retirement records'),
                        'perPageOptions' => [5, 10, 20, 50],
                        'perPageSelectId' => 'retirement_records_per_page',
                        'perPageParam' => 'retirement_per_page',
                        'perPage' => $retirementPerPage,
                    ])
                </div>
            </div>

            <div
                x-cloak
                x-show="archiveConfirmOpen"
                x-transition.opacity
                @keydown.escape.window="archiveConfirmOpen = false"
                class="fixed inset-0 z-[100000] flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="archiveEmployeeModalTitle"
            >
                <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="archiveConfirmOpen = false"></div>

                <form method="POST" :action="archiveAction" class="relative z-10 w-full max-w-sm overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                    @csrf
                    @method('DELETE')

                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-4 py-3">
                        <div>
                            <h2 id="archiveEmployeeModalTitle" class="text-base font-black text-slate-900">{{ __('Archive Employee') }}</h2>
                            <p class="mt-0.5 text-xs text-slate-500" x-text="archiveEmployeeName"></p>
                        </div>
                        <div class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600">
                            <i class="fa-solid fa-triangle-exclamation text-sm" aria-hidden="true"></i>
                        </div>
                    </div>

                    <div class="px-4 py-4 text-center">
                        <p class="text-sm font-bold leading-5 text-blue-950">{{ __('Archive this employee and disable their login access?') }}</p>
                        <p class="mt-2 whitespace-nowrap text-xs leading-5 text-slate-500">{{ __('You can restore the record later from Archived Employees.') }}</p>
                    </div>

                    <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="archiveConfirmOpen = false" class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-[11px] font-black uppercase tracking-widest text-slate-600 transition hover:bg-slate-100">{{ __('Cancel') }}</button>
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-red-600 px-3 py-2 text-[11px] font-black uppercase tracking-widest text-white transition hover:bg-red-700">{{ __('Archive') }}</button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <script>
        const employeeFilterForm = document.getElementById('employeeFilterForm');
        const employeeSearchInput = document.querySelector('[data-autofilter]');
        const employeeDivisionSelect = document.getElementById('division');
        const employeeStatusSelect = document.getElementById('employment_status');
        const employeeYearSelect = document.getElementById('employee_year');
        const employeeSortSelect = document.getElementById('sort');
        const employeeTableBody = document.getElementById('employeeTableBody');
        const employeeTablePagination = document.getElementById('employeeTablePagination');
        const employeeFilterReset = document.getElementById('employeeFilterReset');
        let employeeSearchTimer;

        async function filterEmployees() {
            if (!employeeFilterForm || !employeeTableBody) {
                return;
            }

            const filterUrl = employeeFilterForm.dataset.filterUrl;
            const params = new URLSearchParams(new FormData(employeeFilterForm));

            employeeTableBody.style.opacity = '0.55';

            try {
                const response = await fetch(`${filterUrl}?${params.toString()}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (!response.ok) {
                    throw new Error('Unable to filter employees.');
                }

                const data = await response.json();
                employeeTableBody.innerHTML = data.html;
                if (employeeTablePagination && typeof data.pagination === 'string') {
                    employeeTablePagination.innerHTML = data.pagination;
                }

                const nextUrl = `${employeeFilterForm.action}?${params.toString()}`;
                window.history.replaceState({}, '', nextUrl);
            } catch (error) {
                employeeFilterForm.submit();
            } finally {
                employeeTableBody.style.opacity = '1';
            }
        }

        if (employeeFilterForm) {
            employeeFilterForm.addEventListener('submit', (event) => {
                event.preventDefault();
                filterEmployees();
            });
        }

        if (employeeFilterForm && employeeSearchInput) {
            employeeSearchInput.addEventListener('input', () => {
                clearTimeout(employeeSearchTimer);
                employeeSearchTimer = setTimeout(() => {
                    filterEmployees();
                }, 600);
            });
        }

        if (employeeDivisionSelect) {
            employeeDivisionSelect.addEventListener('change', filterEmployees);
        }

        if (employeeStatusSelect) {
            employeeStatusSelect.addEventListener('change', filterEmployees);
        }

        if (employeeYearSelect) {
            employeeYearSelect.addEventListener('change', filterEmployees);
        }

        if (employeeSortSelect) {
            employeeSortSelect.addEventListener('change', filterEmployees);
        }

        document.querySelectorAll('[data-employee-sort]').forEach((button) => {
            button.addEventListener('click', () => {
                if (!employeeSortSelect) return;
                employeeSortSelect.value = button.dataset.employeeSort;
                filterEmployees();
            });
        });

        if (employeeFilterReset) {
            employeeFilterReset.addEventListener('click', () => {
                employeeSearchInput.value = '';
                employeeDivisionSelect.value = '';
                employeeStatusSelect.value = '';
                employeeYearSelect.value = '{{ $defaultEmployeeYear }}';
                employeeSortSelect.value = 'name_asc';
                filterEmployees();
            });
        }
    </script>
</x-app-layout>


