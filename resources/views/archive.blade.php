<x-app-layout>
    <x-slot name="title">{{ __('Archive') }}</x-slot>

    <div class="space-y-4 p-4 sm:p-6" x-data="{ tabSearch: '' }">
        @if(session('success'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-700">{{ session('success') }}</p>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <input type="search" x-model="tabSearch" placeholder="Search archive tabs…" aria-label="Search archive tabs" class="h-9 w-full max-w-sm rounded-lg border-slate-300 text-sm">
            @if(strtolower(auth()->user()->role ?? '') === 'admin')
                <a href="{{ route('archive.retention') }}" class="inline-flex h-9 items-center gap-2 rounded-lg bg-[#0038a8] px-4 text-xs font-black uppercase tracking-wider text-white shadow-sm transition hover:bg-blue-900">
                    <i class="fa-solid fa-shield-halved"></i>
                    <span>{{ __('Long-Term Retention') }}</span>
                </a>
            @endif
        </div>

        <nav
            aria-label="Archive categories"
            x-init="$nextTick(() => { const el = $el.querySelector('[aria-current=\'page\']'); if (el) el.scrollIntoView({ behavior: 'instant', block: 'nearest', inline: 'center' }); })"
            class="flex w-full min-w-0 flex-nowrap gap-1 overflow-x-auto border-b border-slate-200"
        >
            @foreach($tabs as $key => $label)
                <a data-label="{{ strtolower($label) }}" x-show="$el.dataset.label.includes(tabSearch.toLowerCase())" href="{{ route('archive.index', ['tab' => $key, 'per_page' => $perPage]) }}"
                   @if($tab === $key) aria-current="page" @endif
                   class="shrink-0 whitespace-nowrap border-b-2 px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'border-indigo-700 text-indigo-700' : 'border-transparent text-slate-600 hover:text-indigo-700' }}">
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('archive.index') }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2.5">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <div class="relative min-w-[220px] flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                    <i class="fa-solid fa-magnifying-glass text-xs" aria-hidden="true"></i>
                </span>
                <input type="search" name="search" value="{{ $search }}" placeholder="Search records in {{ $tabs[$tab] }}..." class="h-9 w-full rounded-lg border-slate-300 bg-white pl-9 text-sm">
            </div>
            <select name="retention" aria-label="Filter by retention status" onchange="this.form.submit()" class="h-9 rounded-lg border-slate-300 bg-white text-sm">
                <option value="all" @selected($retentionFilter === 'all')>{{ __('All Retention') }}</option>
                <option value="approaching" @selected($retentionFilter === 'approaching')>{{ __('Approaching Review') }}</option>
            </select>
            <button type="submit" class="h-9 rounded-lg border border-slate-300 bg-white px-4 text-xs font-bold uppercase tracking-wider text-slate-700 hover:bg-slate-100">{{ __('Filter') }}</button>
            @if($search !== '' || $retentionFilter !== 'all')
                <a href="{{ route('archive.index', ['tab' => $tab]) }}" class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold uppercase tracking-wider text-slate-600 hover:bg-slate-100">{{ __('Reset') }}</a>
            @endif
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5">Record</th>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5">{{ str_starts_with($tab, 'utility-') || $tab === 'kiosk-devices' ? 'Category' : ($tab === 'announcements' ? 'Posted by' : 'Employee') }}</th>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5">Original date</th>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5">Archived on</th>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5">Retention / Review Date</th>
                        <th scope="col" class="whitespace-nowrap px-3 py-2.5 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($records as $record)
                        @php($ret = $record->archive_retention ?? [])
                        <tr class="align-top transition-colors hover:bg-slate-50">
                            <td class="px-3 py-2">
                                @if(str_starts_with($tab, 'utility-'))
                                    <span class="font-semibold text-slate-800">{{ $record->name ?? $record->label ?? ($record->year.' · '.$record->salary_grade.' · '.$record->salary_step) }}</span>
                                    <div class="text-[11px] text-slate-500">{{ $record->monthly_salary !== null ? '₱'.number_format((float)$record->monthly_salary, 2) : ($record->legal_basis ?? $record->value) }}</div>
                                @elseif($tab === 'announcements')
                                    <details>
                                        <summary class="cursor-pointer font-semibold text-slate-800">{{ $record->title }}</summary>
                                        <div class="mt-1.5 whitespace-pre-line break-words text-[11px] text-slate-600">{{ $record->content }}</div>
                                    </details>
                                @elseif($tab === 'employees')
                                    <span class="font-semibold text-slate-800">{{ trim($record->firstname.' '.$record->lastname) }}</span>
                                    <div class="text-[11px] text-slate-500">{{ $record->division ?: '—' }} · {{ $record->position ?: '—' }}</div>
                                @elseif($tab === 'kiosk-devices')
                                    <span class="font-semibold text-slate-800">{{ $record->name }}</span>
                                    <div class="text-[11px] text-slate-500">{{ $record->revoked_at ? 'Revoked' : 'Active' }} · Last connected: {{ $record->last_seen_at ?? 'Never' }}</div>
                                @elseif($tab === 'leave')
                                    <details>
                                        <summary class="cursor-pointer font-semibold text-slate-800">{{ $record->leaveType?->name ?? 'Leave' }} #{{ $record->id }}</summary>
                                        <p class="mt-1.5 whitespace-pre-line text-[11px] text-slate-600">{{ $record->reason }}</p>
                                    </details>
                                    <div class="text-[11px] text-slate-500">Status: {{ ucfirst($record->status ?? 'pending') }} · {{ $record->start_date?->format('M j, Y') }} – {{ $record->end_date?->format('M j, Y') }}</div>
                                @elseif($tab === 'travel-orders')
                                    <details>
                                        <summary class="cursor-pointer font-semibold text-slate-800">{{ $record->ta_number ?: 'TA #'.$record->id }}</summary>
                                        <p class="mt-1.5 whitespace-pre-line text-[11px] text-slate-600">{{ $record->purpose }}</p>
                                    </details>
                                    <div class="text-[11px] text-slate-500">{{ $record->places_of_travel }} · {{ $record->travel_date_start?->format('M j, Y') }} – {{ $record->travel_date_end?->format('M j, Y') }}</div>
                                @elseif($tab === 'locator-slips')
                                    <details>
                                        <summary class="cursor-pointer font-semibold text-slate-800">{{ ucfirst($record->type ?? 'Locator Slip') }} #{{ $record->id }}</summary>
                                        <p class="mt-1.5 whitespace-pre-line text-[11px] text-slate-600">{{ $record->purpose }}</p>
                                    </details>
                                    <div class="text-[11px] text-slate-500">{{ $record->destination }} · {{ $record->date_covered?->format('M j, Y') }}</div>
                                @elseif($tab === 'cto')
                                    <details>
                                        <summary class="cursor-pointer font-semibold text-slate-800">{{ ucfirst($record->type ?? 'CTO') }} #{{ $record->id }}</summary>
                                        <p class="mt-1.5 whitespace-pre-line text-[11px] text-slate-600">{{ $record->purpose }}</p>
                                    </details>
                                    <div class="text-[11px] text-slate-500">{{ $record->hours }} hrs · {{ $record->date_start?->format('M j, Y') }} – {{ $record->date_end?->format('M j, Y') }}</div>
                                @elseif($tab === 'pds')
                                    <span class="font-semibold text-slate-800">PDS {{ $record->year }}</span>
                                    <div class="text-[11px] text-slate-500">Date Filed: {{ ($record->submitted_at ?? $record->created_at)?->format('M j, Y') ?? '—' }}</div>
                                @elseif($tab === 'saln')
                                    <span class="font-semibold text-slate-800">SALN {{ $record->as_of_date?->year }} #{{ $record->id }}</span>
                                    <div class="text-[11px] text-slate-500">{{ ucwords(str_replace('_', ' ', $record->type_of_filing)) }} · {{ ucfirst($record->review_status ?? 'pending') }}</div>
                                @elseif($tab === 'system-backups')
                                    <span class="font-mono font-semibold text-slate-800">{{ $record->filename }}</span>
                                    <div class="text-[11px] text-slate-500">{{ $record->type === 'full' ? 'Full Backup' : 'Database Backup' }} · {{ $record->humanSize() }}@if($record->notes) · {{ $record->notes }}@endif</div>
                                @else
                                    <span class="font-semibold text-slate-800">{{ $record->description }}</span>
                                    <div class="text-[11px] text-slate-500">{{ $record->module }} · Time spent {{ $record->page_duration }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-slate-700">
                                @switch($tab)
                                    @case('announcements') {{ $record->author?->display_name ?? '—' }} @break
                                    @case('employees') {{ trim($record->firstname.' '.$record->lastname) }} @break
                                    @case('kiosk-devices') {{ $tabs[$tab] }} @break
                                    @case('system-backups') {{ $record->creator?->name ?? 'System Scheduler' }} @break
                                    @case('leave')
                                    @case('travel-orders')
                                    @case('locator-slips')
                                    @case('saln')
                                    @case('pds')
                                    @case('cto') {{ $record->employee ? trim($record->employee->firstname.' '.$record->employee->lastname) : '—' }} @break
                                    @default {{ str_starts_with($tab, 'utility-') ? $tabs[$tab] : $record->user_name }}
                                @endswitch
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-slate-600">{{ $record->created_at ? \Carbon\Carbon::parse($record->created_at)->format('M j, Y · g:i A') : '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-slate-600">{{ $record->deleted_at ? \Carbon\Carbon::parse($record->deleted_at)->format('M j, Y · g:i A') : '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2">
                                @if(($ret['policy'] ?? 'standard_10y') === 'permanent')
                                    <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-emerald-700">{{ __('Permanent') }}</span>
                                @else
                                    <div class="text-xs font-semibold text-slate-700">{{ $ret['review_date']?->format('M j, Y') ?? '—' }}</div>
                                    @if(($ret['status'] ?? 'active') === 'due')
                                        <span class="mt-0.5 inline-flex rounded-full border border-red-200 bg-red-50 px-2 py-0.5 text-[10px] font-bold uppercase text-red-700">{{ __('Past Review Date') }}</span>
                                    @elseif(($ret['status'] ?? 'active') === 'approaching')
                                        <span class="mt-0.5 inline-flex rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold uppercase text-amber-700">{{ __('Approaching Review') }}</span>
                                    @elseif(($ret['policy'] ?? 'standard_10y') === 'extended')
                                        <span class="mt-0.5 inline-flex rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-700">{{ __('Extended') }}</span>
                                    @else
                                        <span class="text-[10px] text-slate-400">{{ __('10-Year Default') }}</span>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-center">
                                <form method="POST" action="{{ route('archive.restore', ['category' => $tab, 'record' => $record->id]) }}"
                                    data-archive-question="{{ __('Restore this record to its original page?') }}" data-confirm-label="{{ __('Restore') }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" title="{{ __('Restore') }}" aria-label="{{ __('Restore record') }}"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-indigo-700 transition hover:bg-indigo-50">
                                        <i class="fa-solid fa-rotate-left text-xs" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-xs text-slate-500">No archived records in this category.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @include('partials.table-pagination', [
                'paginator' => $records,
                'label' => __('archived records'),
                'perPageOptions' => [5, 10, 20, 50],
                'perPageSelectId' => 'archive_per_page',
                'perPage' => $perPage,
            ])
        </div>
    </div>
</x-app-layout>
