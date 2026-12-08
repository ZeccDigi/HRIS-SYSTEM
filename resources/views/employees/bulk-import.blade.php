<x-app-layout>
    <x-slot name="title">Add New Employee</x-slot>
    <div id="employee-entry-content" class="mx-auto w-full space-y-3 px-1 py-1">
        @include('employees.partials.entry-tabs')
        @include('employees.partials.bulk-upload')
        <div class="space-y-4">
        <fieldset class="min-w-0 space-y-4">
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        @if(isset($credentials))
            <div class="rounded-2xl border border-green-200 bg-green-50 p-5" x-data="{ credentials: @js($credentials), download() {
                const escape = value => {
                    let text = String(value ?? '');
                    if (/^[=+@\-\t\r]/.test(text)) text = &quot;'&quot; + text;
                    return '&quot;' + text.replaceAll('&quot;', '&quot;&quot;') + '&quot;';
                };
                const rows = [['Name', 'HRIS username', 'Personal Email', 'Temporary password', 'Email status'], ...this.credentials.map(item => [item.name, item.username, item.recovery_email, item.temporary_password, item.email_status === 'sent' ? 'Sent' : 'Not sent'])];
                const blob = new Blob(['\ufeff' + rows.map(row => row.map(escape).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob); link.download = 'new-employee-accounts.csv'; link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            } }">
                <h2 class="font-bold text-green-900">{{ count($credentials) }} employee accounts created</h2>
                <p class="mt-2 text-sm text-green-900">Download these login details before leaving this page. Employees must change their temporary password on first login.</p>
                <p class="mt-2 text-sm font-semibold">{{ collect($credentials)->where('email_status', 'sent')->count() }} email(s) sent · {{ collect($credentials)->where('email_status', 'failed')->count() }} not sent</p>
                @if(collect($credentials)->contains(fn ($account) => $account['email_status'] === 'failed'))
                    <p role="alert" class="mt-2 text-sm text-amber-900">Some emails were not sent. The accounts were created; use the downloaded login details and check the mail connection.</p>
                @endif
                <button type="button" @click="download()" class="mt-3 rounded-lg bg-green-800 px-4 py-2 text-sm font-bold text-white">Download account details</button>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr><th class="p-2">Name</th><th class="p-2">HRIS username</th><th class="p-2">Personal Email</th><th class="p-2">Temporary password</th><th class="p-2">Email</th></tr></thead>
                        <tbody>@foreach($credentials as $account)<tr class="border-t border-green-200">
                            @foreach(['name', 'username', 'recovery_email', 'temporary_password'] as $field)<td class="p-2">{{ $account[$field] }}</td>@endforeach
                            <td class="p-2 font-semibold {{ $account['email_status'] === 'sent' ? 'text-green-800' : 'text-amber-900' }}" title="{{ $account['email_message'] }}">{{ $account['email_status'] === 'sent' ? 'Sent' : 'Not sent' }}</td>
                        </tr>@endforeach</tbody>
                    </table>
                </div>
            </div>
        @endif

        @if(!empty($notice))
            <p role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ $notice }}</p>
        @endif

        @if(isset($source))
            @php
                $sourceGrid = $source['sheets'][$source['sheet']];
                $sourceHeadings = $sourceGrid[$source['header']];
            @endphp
            <form method="POST" action="{{ route('employees.bulk.map') }}" class="space-y-3 rounded-xl border border-slate-200 bg-white p-3">
                @csrf
                <input type="hidden" name="source_token" value="{{ $source['token'] }}">
                <h2 class="font-bold text-slate-900">Match your list columns</h2>
                <p class="text-xs text-slate-500">Match columns, then open the editable table. Leave missing fields as Fill in table.</p>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="text-sm font-semibold">Sheet
                        <select name="sheet" class="mt-1 block rounded-lg border-slate-300 text-sm">@foreach(array_keys($source['sheets']) as $name)<option value="{{ $name }}" @selected($source['sheet'] === $name)>{{ $name }}</option>@endforeach</select>
                    </label>
                    <label class="text-sm font-semibold">Heading row
                        <input type="number" name="header" value="{{ $source['header'] }}" min="1" max="1000" class="mt-1 block w-28 rounded-lg border-slate-300 text-sm">
                    </label>
                    @if($needsDateOrder ?? false)
                    <label class="text-xs font-semibold">Read dates as
                        <select name="date_order" class="mt-1 block rounded-lg border-slate-300 text-sm">@foreach(['auto' => 'Choose date order', 'dmy' => 'Day / Month / Year', 'mdy' => 'Month / Day / Year'] as $value => $label)<option value="{{ $value }}" @selected($source['date_order'] === $value)>{{ $label }}</option>@endforeach</select>
                    </label>
                    @else
                        <input type="hidden" name="date_order" value="{{ $source['date_order'] }}">
                    @endif
                    <button name="mode" value="headers" class="rounded-lg border border-blue-200 px-4 py-2 text-sm font-bold text-blue-800">Show columns</button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach(\App\Services\EmployeeImportSheetReader::LABELS as $field => $label)
                        <label class="text-sm font-semibold">{{ $label }}
                            <select name="mapping[{{ $field }}]" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Fill in table</option>
                                @foreach($sourceHeadings as $column => $heading)<option value="{{ $column }}" @selected((string) ($mapping[$field] ?? '') === (string) $column)>{{ \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column + 1) }} — {{ $heading ?: '(blank heading)' }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <p class="text-sm font-semibold text-slate-700">Source preview (first 8 populated rows)</p>
                <div class="max-h-64 overflow-auto">
                    <table class="w-full text-left text-xs"><tbody>
                        @foreach(array_slice($sourceGrid, 0, 8, true) as $line => $cells)
                            <tr class="{{ $line === $source['header'] ? 'bg-blue-50 font-bold' : '' }}"><th class="whitespace-nowrap border p-2">Row {{ $line }}</th>@foreach($cells as $cell)<td class="whitespace-nowrap border p-2">{{ $cell }}</td>@endforeach</tr>
                        @endforeach
                    </tbody></table>
                </div>
                <button name="mode" value="apply" class="rounded-lg bg-blue-800 px-4 py-2 text-sm font-bold text-white">Open editable table</button>
            </form>
        @endif

        @if(isset($rows))
            @php($editValues = collect($rows)->mapWithKeys(fn ($row) => [$row['line'] => $row['data']])->all())
            @php($initialErrors = collect($rows)->mapWithKeys(fn ($row) => [
                $row['line'] => collect($row['field_errors'] ?? [])->map(fn ($errs, $h) => array_map(fn ($e) => \App\Support\EmployeeImportFeedback::compact($e, $h), $errs))->all(),
            ])->all())
            <form id="bulk-confirm" method="POST" action="{{ route('employees.bulk.store') }}" class="space-y-3 rounded-xl border border-slate-200 bg-white p-3"
                x-data="{
                    edits: @js($editValues),
                    errors: @js($initialErrors),
                    token: @js($token),
                    dateOrder: @js($dateOrder ?? 'auto'),
                    hasErrors: @js($hasErrors),
                    salaryRates: @js($salaryRates ?? []),
                    removed: [],
                    dirty: false,
                    saving: false,
                    checking: false,
                    checkError: '',
                    matchingRate(line) {
                        const row = this.edits[line] || {};
                        if (!row.salary_grade || !row.salary_step || !row.salary_schedule_year) return null;
                        return this.salaryRates.find(r => r.salary_grade === row.salary_grade && r.salary_step === row.salary_step && String(r.year) === String(row.salary_schedule_year)) || null;
                    },
                    updateRowSalary(line) {
                        const row = this.edits[line];
                        if (!row) return;
                        if (row.salary_grade && !row.salary_schedule_year) {
                            row.salary_schedule_year = '{{ now()->year }}';
                        }
                        const rate = this.matchingRate(line);
                        if (rate) row.monthly_salary = rate.monthly_salary;
                    },
                    async checkRecords() {
                        if (this.checking || this.saving || this.removed.length === {{ count($rows) }}) return;
                        this.checking = true;
                        this.checkError = '';
                        try {
                            const res = await fetch('{{ route('employees.bulk.review') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({
                                    token: this.token,
                                    edits: JSON.stringify(this.edits),
                                    omit: JSON.stringify(this.removed),
                                    date_order: this.dateOrder
                                })
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) {
                                this.checkError = data.message || (data.errors ? Object.values(data.errors).flat()[0] : 'Could not check records. Please try again.');
                                return;
                            }
                            this.token = data.token;
                            this.edits = data.edits;
                            this.errors = data.errors;
                            this.hasErrors = data.hasErrors;
                            this.dirty = false;
                            if (data.notice) this.checkError = data.notice;
                        } catch (e) {
                            this.checkError = 'Network error while checking records. Please try again.';
                        } finally {
                            this.checking = false;
                        }
                    }
                }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf
                <input type="hidden" name="token" :value="token">
                <input type="hidden" name="edits" :value="JSON.stringify(edits)">
                <input type="hidden" name="omit" :value="JSON.stringify(removed)">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-slate-900" x-text="'Review and complete ' + ({{ count($rows) }} - removed.length) + ' employee records'">Review and complete {{ count($rows) }} employee records</h2>
                    </div>
                    @if($needsDateOrder ?? false)
                    <label class="text-xs font-semibold">Read dates as
                        <select name="date_order" x-model="dateOrder" class="mt-1 block rounded-lg border-slate-300 text-xs">@foreach(['auto' => 'Choose date order', 'dmy' => 'Day / Month / Year', 'mdy' => 'Month / Day / Year'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                    </label>
                    @else
                        <input type="hidden" name="date_order" :value="dateOrder">
                    @endif
                </div>
                <p x-show="checkError" x-text="checkError" x-cloak role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700"></p>
                <p x-show="dirty" x-cloak class="text-sm font-semibold text-amber-800">Changes have not been checked yet. Select Check records.</p>
                <p x-show="!dirty" style="font-size:11px;line-height:1.4" class="font-medium" :class="hasErrors ? 'text-red-700' : 'text-green-800'" x-text="hasErrors ? 'Correct the highlighted cells, then check records again.' : 'All records passed. You can now create the employee accounts.'"></p>
                <div class="max-h-[36rem] overflow-auto rounded-lg border border-slate-200">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 z-30 bg-slate-100">
                            <tr>
                                <th class="sticky left-0 z-40 w-12 min-w-[3rem] whitespace-nowrap bg-slate-100 p-2">Row</th>
                                @foreach(\App\Services\EmployeeImportSheetReader::LABELS as $heading => $label)
                                    @php($stickyHead = match ($heading) {
                                        'firstname' => 'sticky left-[3rem] z-40 min-w-[11rem] bg-slate-100',
                                        'lastname' => 'sticky left-[14rem] z-40 min-w-[11rem] border-r border-slate-300 bg-slate-100 shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]',
                                        default => '',
                                    })
                                    <th class="whitespace-nowrap p-2 {{ $stickyHead }}">{{ $label }}@unless(in_array($heading, ['middlename', 'hris_username', 'rfid_number', 'salary_grade', 'salary_step', 'salary_schedule_year', 'monthly_salary'])) * @endunless</th>
                                @endforeach
                                <th class="whitespace-nowrap p-2">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr class="border-t border-slate-200" x-show="!removed.includes('{{ $row['line'] }}')">
                                    <th class="sticky left-0 z-20 w-12 min-w-[3rem] bg-white p-2">{{ $row['line'] }}</th>
                                    @foreach(\App\Services\EmployeeImportSheetReader::LABELS as $heading => $label)
                                        @php($stickyCell = match ($heading) {
                                            'firstname' => 'sticky left-[3rem] z-20 min-w-[11rem] bg-white',
                                            'lastname' => 'sticky left-[14rem] z-20 min-w-[11rem] border-r border-slate-200 bg-white shadow-[4px_0_8px_-4px_rgba(15,23,42,0.12)]',
                                            default => '',
                                        })
                                        <td class="align-top p-2 {{ $stickyCell }}" :class="{ 'bg-red-50': (errors['{{ $row['line'] }}']?.['{{ $heading }}'] || []).length > 0 }">
                                            @if(in_array($heading, ['division', 'employment_status']))
                                                @php($options = $heading === 'division' ? $divisions : ['Regular', 'Job Order', 'Contract of Service'])
                                                <select id="import-{{ $row['line'] }}-{{ $heading }}" aria-label="{{ $label }} for row {{ $row['line'] }}" x-model="edits[{{ $row['line'] }}]['{{ $heading }}']" class="block rounded-lg border px-2 py-1 text-xs" :class="(errors['{{ $row['line'] }}']?.['{{ $heading }}'] || []).length > 0 ? 'border-red-400' : 'border-slate-300'" style="width:{{ $heading === 'division' ? '26rem' : '14rem' }};min-width:{{ $heading === 'division' ? '26rem' : '14rem' }};padding-right:2.5rem" :title="edits[{{ $row['line'] }}]['{{ $heading }}']" :aria-invalid="(errors['{{ $row['line'] }}']?.['{{ $heading }}'] || []).length > 0 ? 'true' : 'false'">
                                                    <option value="">Select {{ strtolower($label) }}</option>
                                                    @if(filled($row['data'][$heading]) && !in_array($row['data'][$heading], $options))<option value="{{ $row['data'][$heading] }}">{{ $row['data'][$heading] }} (choose a valid option)</option>@endif
                                                    @foreach($options as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
                                                </select>
                                            @elseif($heading === 'salary_grade')
                                                <select id="import-{{ $row['line'] }}-salary_grade" aria-label="{{ $label }} for row {{ $row['line'] }}" x-model="edits[{{ $row['line'] }}]['salary_grade']" @change="updateRowSalary({{ $row['line'] }})" class="block w-36 min-w-[9rem] rounded-lg border px-2 py-1 text-xs" :class="(errors['{{ $row['line'] }}']?.['salary_grade'] || []).length > 0 ? 'border-red-400' : 'border-slate-300'" style="padding-right:2rem">
                                                    <option value="">No salary grade</option>
                                                    @foreach($salaryGrades ?? [] as $sg)<option value="{{ $sg }}">{{ $sg }}</option>@endforeach
                                                </select>
                                            @elseif($heading === 'salary_step')
                                                <select id="import-{{ $row['line'] }}-salary_step" aria-label="{{ $label }} for row {{ $row['line'] }}" x-model="edits[{{ $row['line'] }}]['salary_step']" @change="updateRowSalary({{ $row['line'] }})" class="block w-28 min-w-[7rem] rounded-lg border px-2 py-1 text-xs" :class="(errors['{{ $row['line'] }}']?.['salary_step'] || []).length > 0 ? 'border-red-400' : 'border-slate-300'" style="padding-right:2rem">
                                                    <option value="">Select step</option>
                                                    @foreach($salarySteps ?? [] as $stepOpt)<option value="{{ $stepOpt }}">{{ $stepOpt }}</option>@endforeach
                                                </select>
                                            @elseif($heading === 'salary_schedule_year')
                                                <select id="import-{{ $row['line'] }}-salary_schedule_year" aria-label="{{ $label }} for row {{ $row['line'] }}" x-model="edits[{{ $row['line'] }}]['salary_schedule_year']" @change="updateRowSalary({{ $row['line'] }})" class="block w-28 min-w-[7rem] rounded-lg border px-2 py-1 text-xs" :class="(errors['{{ $row['line'] }}']?.['salary_schedule_year'] || []).length > 0 ? 'border-red-400' : 'border-slate-300'" style="padding-right:2rem">
                                                    <option value="">Year</option>
                                                    @foreach($salaryYears ?? [] as $sYear)<option value="{{ $sYear }}">{{ $sYear }}</option>@endforeach
                                                </select>
                                            @elseif($heading === 'monthly_salary')
                                                <div class="relative w-40">
                                                    <span aria-hidden="true" class="pointer-events-none absolute inset-y-0 z-10 flex items-center text-xs font-semibold text-slate-500" style="left:0.65rem">₱</span>
                                                    <input id="import-{{ $row['line'] }}-monthly_salary" aria-label="{{ $label }} for row {{ $row['line'] }}" type="text" inputmode="decimal" x-model="edits[{{ $row['line'] }}]['monthly_salary']" :readonly="!!matchingRate({{ $row['line'] }})" placeholder="0.00" class="w-40 rounded-lg border py-1 pr-2 text-xs" style="padding-left:1.75rem" :class="[(errors['{{ $row['line'] }}']?.['monthly_salary'] || []).length > 0 ? 'border-red-400' : 'border-slate-300', matchingRate({{ $row['line'] }}) ? 'bg-slate-50 text-slate-600' : 'bg-white']">
                                                </div>
                                            @else
                                                <input id="import-{{ $row['line'] }}-{{ $heading }}" aria-label="{{ $label }} for row {{ $row['line'] }}" type="text" x-model="edits[{{ $row['line'] }}]['{{ $heading }}']" maxlength="{{ $heading === 'hris_username' ? 64 : 255 }}" placeholder="{{ $heading === 'hris_username' ? 'Auto-suggest if blank' : ($heading === 'service_start_date' ? 'e.g. 31 Jan 2026' : $label) }}" class="{{ in_array($heading, ['firstname', 'lastname']) ? 'w-40' : 'w-48' }} rounded-lg border px-2 py-1 text-xs" :class="(errors['{{ $row['line'] }}']?.['{{ $heading }}'] || []).length > 0 ? 'border-red-400' : 'border-slate-300'" :aria-invalid="(errors['{{ $row['line'] }}']?.['{{ $heading }}'] || []).length > 0 ? 'true' : 'false'">
                                                @if($heading === 'hris_username')<p class="mt-1 text-slate-500">@dmw.gov.ph</p>@endif
                                            @endif
                                            <template x-for="err in (errors['{{ $row['line'] }}']?.['{{ $heading }}'] || [])" :key="err">
                                                <p class="import-cell-error mt-1 max-w-48 text-red-700" style="font-size:10px;line-height:1.3" x-text="err"></p>
                                            </template>
                                        </td>
                                    @endforeach
                                    <td class="p-2 align-top"><button type="button" @click="if (!removed.includes('{{ $row['line'] }}')) removed.push('{{ $row['line'] }}'); dirty = true" :disabled="saving" aria-label="Remove row {{ $row['line'] }} from employee list" class="rounded-lg border border-red-200 bg-white px-3 py-1 text-xs font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50">Remove</button></td>
                                </tr>
                            @endforeach
                            <tr x-show="removed.length === {{ count($rows) }}" x-cloak><td colspan="{{ count(\App\Services\EmployeeImportSheetReader::LABELS) + 2 }}" class="p-4 text-center text-xs text-slate-500">No rows remaining. Upload another employee list.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="button" @click="checkRecords()" :disabled="checking || saving || removed.length === {{ count($rows) }}" class="rounded-lg border border-blue-200 px-4 py-2 text-sm font-bold text-blue-800 disabled:opacity-50" x-text="checking ? 'Checking…' : 'Check records'">Check records</button>
                    <button type="submit" x-show="!hasErrors" x-cloak :disabled="saving || dirty || checking" class="rounded-lg bg-blue-800 px-4 py-2 text-sm font-bold text-white disabled:opacity-50" x-text="saving ? 'Please wait…' : 'Create ' + ({{ count($rows) }} - removed.length) + ' employee accounts'">Create {{ count($rows) }} employee accounts</button>
                </div>
            </form>
        @endif
        </fieldset>
        </div>
    </div>
</x-app-layout>

