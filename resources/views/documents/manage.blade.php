<x-app-layout>
    <x-slot name="title">{{ $title }}</x-slot>

    @php
        $isPds = $documentType === 'pds';
        $documentLabel = $isPds ? 'PDS' : 'SALN';
        $tabs = ['pending' => 'Pending '.$documentLabel, 'all' => 'All '.$documentLabel];
    @endphp

    <div class="px-1 py-3 sm:px-2 lg:px-3">
        <div class="mb-4 flex items-center justify-end gap-2">
            <label for="document-year" class="text-sm font-semibold text-gray-700">Year</label>
            <select id="document-year" name="year" form="document-filters" onchange="this.form.requestSubmit()" class="h-10 w-28 rounded-lg border-gray-300 bg-white pl-4 pr-10 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @foreach($years as $option)
                    <option value="{{ $option }}" @selected((int) $year === (int) $option)>{{ $option }}</option>
                @endforeach
            </select>
        </div>

        <nav class="mb-6 flex gap-8 overflow-x-auto border-b border-gray-200" aria-label="{{ $documentLabel }} requests">
            @foreach($tabs as $key => $label)
                <a href="{{ route($indexRoute, ['tab' => $key, 'year' => $year, 'search' => $search, 'per_page' => $perPage]) }}" class="whitespace-nowrap border-b-2 px-1 py-4 text-sm font-bold uppercase tracking-widest {{ $tab === $key ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <form id="document-filters" method="GET" action="{{ route($indexRoute) }}" class="mb-4 flex min-w-0 flex-col gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2 sm:flex-row sm:items-center">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <div class="relative min-w-0 sm:flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm" aria-hidden="true"></i></span>
                <input type="search" name="search" value="{{ $search }}" placeholder="Search employee or division..." aria-label="Search submitted {{ $documentLabel }} requests" class="h-9 w-full rounded-lg border-gray-300 pl-10 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <button class="h-9 rounded-lg border border-gray-300 bg-white px-4 text-xs font-bold uppercase tracking-wider text-gray-700 transition hover:bg-gray-50">Search</button>
        </form>

        <section class="overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-sm">
            <div class="w-full min-w-0 overflow-x-auto">
                <table class="w-full divide-y divide-slate-200 text-left">
                    <thead class="border-b border-slate-300 bg-slate-50 [&_th]:bg-slate-50">
                        <tr>
                            @foreach(['Date Submitted', 'Employee', 'Division', 'Year', 'Status', 'Action'] as $heading)
                                <th scope="col" class="whitespace-nowrap px-3 py-3 text-center text-[10px] font-black uppercase leading-4 tracking-wider text-gray-500">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($requests as $entry)
                            <tr class="transition-colors hover:bg-slate-50">
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs text-slate-600">{{ $entry['submitted_at']->timezone('Asia/Manila')->format('M d, Y h:i A') }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs font-semibold text-slate-800">{{ $entry['employee']->firstname }} {{ $entry['employee']->lastname }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs text-slate-600">{{ $entry['employee']->division ?: '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center text-xs text-slate-600">{{ $entry['year'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                    <span class="inline-flex whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-bold uppercase {{ $entry['status'] === 'approved' ? 'bg-emerald-50 text-emerald-700' : (in_array($entry['status'], ['rejected', 'returned']) ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ in_array($entry['status'], ['rejected', 'returned']) ? ($isPds ? 'Returned' : 'Rejected') : ($entry['status'] === 'pending' ? 'To Review' : ucfirst($entry['status'])) }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-center">
                                    <a href="{{ $isPds ? route('employees.pds.show', ['employee' => $entry['employee'], 'year' => $entry['year'], 'documents_tab' => $tab.'-pds']) : route('employees.show', ['employee' => $entry['employee'], 'tab' => 'saln', 'saln_year' => $entry['year'], 'documents_tab' => $tab.'-saln']) }}" @if($isPds) data-no-transition @endif title="View {{ $documentLabel }} records" aria-label="View {{ $documentLabel }} records for {{ $entry['employee']->firstname }} {{ $entry['employee']->lastname }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"><i class="fa-solid fa-eye text-sm" aria-hidden="true"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">No submitted {{ $documentLabel }} requests match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('partials.table-pagination', [
                'paginator' => $requests,
                'label' => $isPds ? __('PDS requests') : __('SALN requests'),
                'perPageOptions' => [5, 10, 20, 50],
                'perPageSelectId' => $documentType.'_requests_per_page',
                'perPage' => $perPage,
            ])
        </section>
    </div>
</x-app-layout>
