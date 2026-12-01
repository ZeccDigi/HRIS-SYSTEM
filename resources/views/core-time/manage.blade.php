<x-app-layout>
    <x-slot name="title">Manage Core Time</x-slot>
    <div class="space-y-4 px-1 py-3 sm:px-2 lg:px-3">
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
                    <a href="{{ route('hr.core-time.index', ['status' => $key, 'year' => $year, 'search' => $search, 'per_page' => $perPage]) }}" class="whitespace-nowrap border-b-2 px-1 py-4 text-sm font-bold uppercase tracking-widest transition-colors duration-200 {{ $status === $key ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <form id="core-time-filters" method="GET" class="mb-4 flex min-w-0 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <input type="search" name="search" value="{{ $search }}" aria-label="Search employees or divisions" placeholder="Search employee or division..." class="h-9 min-w-0 flex-1 rounded-lg border-gray-300 text-sm shadow-sm">
            <button class="rounded-lg border border-gray-300 bg-white px-4 text-xs font-bold uppercase tracking-wider text-gray-700">Search</button>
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
                                <th scope="col" class="px-2 py-3 text-center text-[10px] font-black uppercase leading-4 tracking-wider text-gray-500">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($requests as $record)
                            <tr class="transition-colors hover:bg-slate-50">
                                <td class="whitespace-nowrap px-2 py-2.5 text-center text-xs text-slate-600">{{ $record->created_at->timezone('Asia/Manila')->format('M d, Y') }}</td>
                                <td class="break-words px-2 py-2.5 text-center text-xs font-semibold text-slate-800">{{ $record->employee?->firstname }} {{ $record->employee?->lastname }}</td>
                                <td class="break-words px-2 py-2.5 text-center text-xs text-slate-600">{{ $record->employee?->division ?: '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-2.5 text-center text-xs text-slate-600">{{ $record->core_time_start_date->format('M d, Y') }} to {{ $record->core_time_end_date->format('M d, Y') }}</td>
                                <td class="px-2 py-2.5 text-center">
                                    <span class="inline-flex whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-bold uppercase {{ $record->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($record->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ $record->status === 'pending' ? 'To Review' : ucfirst($record->status) }}</span>
                                    @if($record->schedule_state)<span class="mt-1 block text-[10px] font-semibold {{ $record->schedule_state === 'Active' ? 'text-emerald-700' : 'text-slate-500' }}">{{ $record->schedule_state }}</span>@endif
                                </td>
                                <td class="px-2 py-2.5 text-center"><a href="{{ route('employees.show', ['employee' => $record->employee_id, 'tab' => 'core-time', 'core_time_request' => $record->id]) }}" title="View core-time request" aria-label="View core-time request for {{ $record->employee?->firstname }} {{ $record->employee?->lastname }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"><i class="fa-solid fa-eye text-sm" aria-hidden="true"></i></a></td>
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
    </div>
</x-app-layout>
