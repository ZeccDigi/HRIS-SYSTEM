<x-app-layout>
    <x-slot name="title">My Core Time</x-slot>
    <div class="px-1 py-3 sm:px-2 lg:px-3" x-data="{
        modalMode: @js($openEdit ? 'edit' : 'create'),
        createDefaults: @js($createDefaults),
        editDefaults: @js($editDefaults),
        storeUrl: @js(route('core-time.store')),
        updateUrl: @js($pending ? route('core-time.update', $pending) : route('core-time.store')),
        openCoreTimeModal(mode) {
            this.modalMode = mode === 'edit' && this.editDefaults ? 'edit' : 'create';
            const data = this.modalMode === 'edit' ? this.editDefaults : this.createDefaults;
            if (data) {
                const start = document.getElementById('core_time_start_date');
                const end = document.getElementById('core_time_end_date');
                if (start) {
                    start.value = data.core_time_start_date || '';
                    if (start._flatpickr) start._flatpickr.setDate(start.value, false);
                }
                if (end) {
                    end.value = data.core_time_end_date || '';
                    if (end._flatpickr) end._flatpickr.setDate(end.value, false);
                }
                document.querySelectorAll('[data-core-day][data-core-slot]').forEach((input) => {
                    const day = input.dataset.coreDay;
                    const slot = input.dataset.coreSlot;
                    input.value = data.core_time_schedule?.[day]?.[slot] ?? '';
                });
                const reason = document.getElementById('core-time-reason');
                if (reason) reason.value = data.reason ?? '';
                const copyBox = document.getElementById('apply-monday-core-time');
                if (copyBox) copyBox.checked = false;
            }
            $dispatch('open-modal', 'core-time-request');
        }
    }">
        @if(session('success'))<p role="status" class="mb-4 border-l-4 border-green-500 bg-green-100 p-4 text-sm text-green-700">{{ session('success') }}</p>@endif
        <div class="mb-3 flex flex-wrap items-center justify-end gap-3">
            <form action="{{ route('core-time.index') }}" method="GET" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="status" value="{{ $status }}"><input type="hidden" name="search" value="{{ $search }}">
                <label for="core-time-year" class="text-sm font-semibold text-gray-700">Year</label>
                <select id="core-time-year" name="year" onchange="this.form.submit()" class="h-10 w-28 rounded-lg border-gray-300 bg-white text-sm shadow-sm">@foreach($yearOptions as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach</select>
            </form>
            <button type="button" @click="openCoreTimeModal('create')" class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-900 px-4 py-2.5 text-xs font-black uppercase tracking-widest text-white transition hover:bg-blue-800"><i class="fa-solid fa-plus" aria-hidden="true"></i>Request Core Time</button>
        </div>
        <section class="rounded-2xl border border-slate-100 bg-white p-2 shadow-sm sm:p-3">
            <nav class="mb-4 flex gap-8 border-b border-gray-200" aria-label="Core time tabs">
                @foreach(['requests' => 'Core Time', 'designation' => 'Designation'] as $key => $label)
                <a href="{{ route('core-time.index', ['tab' => $key, 'year' => $year]) }}" @if($tab === $key) aria-current="page" @endif class="whitespace-nowrap border-b-2 px-1 py-4 text-sm font-bold uppercase tracking-widest {{ $tab === $key ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">{{ $label }}</a>
                @endforeach
            </nav>
            @if($tab === 'designation')
                <div data-core-designation class="p-2 sm:p-3">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><h2 class="text-base font-bold text-slate-900">Latest Approved Core Time</h2>@if($designation)<span class="rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">{{ $designation->schedule_state }}</span>@endif</div>
                    @include('core-time.partials.schedule', ['schedule' => $designation?->core_time_schedule ?? $employee->core_time_schedule, 'start' => $designation?->core_time_start_date ?? $employee->core_time_start_date, 'end' => $designation?->core_time_end_date ?? $employee->core_time_end_date])
                    @if($designation)<a href="{{ route('core-time.show', $designation) }}" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-blue-800"><i class="fa-regular fa-eye" aria-hidden="true"></i>View approved request</a>@endif
                </div>
            @else
                <form action="{{ route('core-time.index') }}" method="GET" class="mb-4 flex flex-wrap items-center gap-2">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <div class="relative min-w-[220px] flex-1">
                        <label for="core-time-search" class="sr-only">Search core-time requests</label>
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400" aria-hidden="true">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M21 21l-4.35-4.35M10.75 18.5a7.75 7.75 0 100-15.5 7.75 7.75 0 000 15.5z" />
                            </svg>
                        </span>
                        <input
                            id="core-time-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search status or effective date..."
                            @input.debounce.400ms="$el.form.submit()"
                            @search="$el.form.submit()"
                            @if($search !== '') autofocus onfocus="this.setSelectionRange(this.value.length, this.value.length)" @endif
                            class="block h-9 w-full rounded-lg border-gray-300 pl-10 pr-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                    </div>
                    <select name="month" aria-label="Filter by month" onchange="this.form.submit()" class="h-9 rounded-lg border-gray-300 bg-white text-sm shadow-sm">
                        <option value="">All Months</option>
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected((string) $month === (string) $m)>{{ date('F', mktime(0, 0, 0, $m, 1)) }}</option>
                        @endfor
                    </select>
                    <select name="status" aria-label="Filter by approval status" onchange="this.form.submit()" class="h-9 rounded-lg border-gray-300 bg-white text-sm shadow-sm">
                        <option value="">All Statuses</option>
                        @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <a href="{{ route('core-time.index', ['year' => $year]) }}" class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-4 text-xs font-bold uppercase tracking-wider text-gray-700 hover:bg-gray-50">Reset</a>
                </form>
                <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <table data-core-request-table class="w-full min-w-[680px] divide-y divide-gray-100 text-center">
                        <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-gray-500"><tr><th class="px-3 py-3">Date Filed</th><th class="px-3 py-3">Effective Period</th><th class="px-3 py-3">Schedule Status</th><th class="px-3 py-3">Approval Status</th><th class="px-3 py-3">Actions</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 text-sm text-slate-700">@forelse($requests as $record)<tr class="hover:bg-slate-50/50"><td class="whitespace-nowrap px-3 py-4">{{ $record->created_at->format('M d, Y') }}</td><td class="whitespace-nowrap px-3 py-4">{{ $record->core_time_start_date->format('M d, Y') }} to {{ $record->core_time_end_date->format('M d, Y') }}</td><td class="px-3 py-4">@if($record->schedule_state)<span class="rounded-full px-3 py-1 text-xs font-semibold {{ $record->schedule_state === 'Active' ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-500' }}">{{ $record->schedule_state }}</span>@else<span class="text-slate-400">—</span>@endif</td><td class="px-3 py-4"><span class="rounded-full px-3 py-1 text-xs font-semibold {{ match($record->status) { 'approved' => 'bg-green-50 text-green-700', 'rejected' => 'bg-red-50 text-red-700', default => 'bg-amber-50 text-amber-700' } }}">{{ ucfirst($record->status) }}</span></td><td class="px-3 py-4"><div class="inline-flex items-center justify-center gap-1"><a href="{{ route('core-time.show', $record) }}" aria-label="View core-time request filed {{ $record->created_at->format('M d, Y') }}" title="View request" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 hover:bg-indigo-50"><i class="fa-solid fa-eye" aria-hidden="true"></i></a>@if($record->status === 'pending')<button type="button" @click="openCoreTimeModal('edit')" aria-label="Edit pending core-time request filed {{ $record->created_at->format('M d, Y') }}" title="Edit pending request" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-blue-700 hover:bg-blue-50"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>@endif</div></td></tr>@empty<tr><td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">No core-time requests found.</td></tr>@endforelse</tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $requests->links() }}</div>
            @endif
        </section>
        <x-modal name="core-time-request" maxWidth="4xl" panelStyle="width:min(92vw,820px);border-radius:1rem" :show="$errors->any() || $openEdit" focusable>
            <div class="flex flex-col" style="height:min(80dvh,720px);max-height:calc(100dvh - 40px)">
            <div class="flex shrink-0 items-center justify-between bg-blue-900 px-5 py-4 text-white">
                <div><p class="text-[10px] font-black uppercase tracking-[0.22em] text-blue-100">Request Form</p><h2 class="mt-1 text-xl font-black" x-text="modalMode === 'edit' ? 'Edit Pending Core-Time Request' : 'Request Core Time'">{{ $openEdit ? 'Edit Pending Core-Time Request' : 'Request Core Time' }}</h2></div>
                <button type="button" @click="$dispatch('close-modal', 'core-time-request')" aria-label="Close core-time request" class="inline-flex h-9 w-9 items-center justify-center rounded-full text-white hover:bg-white/15"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <form id="core-time-request-form" method="POST" :action="modalMode === 'edit' ? updateUrl : storeUrl" action="{{ $openEdit && $pending ? route('core-time.update', $pending) : route('core-time.store') }}" class="flex min-h-0 flex-1 flex-col" x-data="{ coreTimeEditing: true }">
                @csrf
                <template x-if="modalMode === 'edit'"><input type="hidden" name="_method" value="PUT"></template>
                <div data-core-time-modal-body class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-4">
                    @if($errors->any())<div role="alert" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                    @include('employees.partials.core-time-fields', ['employee' => $formEmployee, 'requestMode' => true, 'compactRequest' => true])
                    <div class="mt-4"><label for="core-time-reason" class="text-sm font-semibold text-slate-700">Reason / note (optional)</label><textarea id="core-time-reason" name="reason" maxlength="2000" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ old('reason', $openEdit ? $pending?->reason : '') }}</textarea></div>
                </div>
                <div class="flex shrink-0 items-center justify-end gap-3 border-t border-slate-100 bg-white px-5 py-3">
                    <button type="button" @click="$dispatch('close-modal', 'core-time-request')" class="rounded-xl border border-slate-300 px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button class="rounded-xl bg-blue-900 px-4 py-2.5 text-xs font-black uppercase tracking-widest text-white hover:bg-blue-800" x-text="modalMode === 'edit' ? 'Update Request' : 'Submit Request'">{{ $openEdit ? 'Update Request' : 'Submit Request' }}</button>
                </div>
            </form>
            </div>
        </x-modal>
    </div>
</x-app-layout>
