<x-app-layout>
    <x-slot name="title">{{ __('Long-Term Retention') }}</x-slot>

    <div class="space-y-4 p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="{{ route('archive.index') }}" class="inline-flex w-fit items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition-colors hover:bg-slate-50">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    {{ __('Back to Archive') }}
                </a>
                <h1 class="mt-3 text-xl font-black text-slate-900">{{ __('Long-Term Retention') }}</h1>
            </div>
            <span class="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-[11px] font-bold text-[#0038a8]">
                {{ __('Fixed Retention: 10 Years') }}
            </span>
        </div>

        @if(session('success'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-700">{{ session('success') }}</p>
        @endif
        @if(session('error'))
            <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-700">{{ session('error') }}</p>
        @endif
        @if($errors->any())
            <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-700">{{ $errors->first() }}</p>
        @endif

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">{{ __('Past 10 Years (Ready for Disposal)') }}</p>
                <p class="mt-1 text-xl font-black text-red-600">{{ $counts['due'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">{{ __('Approaching (90 Days)') }}</p>
                <p class="mt-1 text-xl font-black text-amber-600">{{ $counts['approaching'] }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">{{ __('Within 10 Years') }}</p>
                <p class="mt-1 text-xl font-black text-[#0038a8]">{{ $counts['active'] }}</p>
            </div>
        </div>

        <form method="GET" action="{{ route('archive.retention') }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-2.5 shadow-2xs">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <input type="search" name="search" value="{{ $search }}" placeholder="Search archived records..." class="h-9 min-w-[200px] flex-1 rounded-lg border-slate-300 text-xs">
            <select name="category" onchange="this.form.submit()" class="h-9 rounded-lg border-slate-300 text-xs">
                <option value="all" @selected($categoryFilter === 'all')>{{ __('All Categories') }}</option>
                @foreach($tabs as $key => $label)
                    <option value="{{ $key }}" @selected($categoryFilter === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="h-9 rounded-lg border-slate-300 text-xs">
                <option value="due" @selected($statusFilter === 'due')>{{ __('Past 10 Years') }}</option>
                <option value="approaching" @selected($statusFilter === 'approaching')>{{ __('Approaching (90 Days)') }}</option>
                <option value="active" @selected($statusFilter === 'active')>{{ __('Within 10 Years') }}</option>
                <option value="all" @selected($statusFilter === 'all')>{{ __('All Archived') }}</option>
            </select>
            <button type="submit" class="h-9 rounded-lg bg-[#0038a8] px-4 text-xs font-bold uppercase tracking-wider text-white">{{ __('Filter') }}</button>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="whitespace-nowrap px-3 py-2.5">{{ __('Category') }}</th>
                        <th class="whitespace-nowrap px-3 py-2.5">{{ __('Record') }}</th>
                        <th class="whitespace-nowrap px-3 py-2.5">{{ __('Archived On') }}</th>
                        <th class="whitespace-nowrap px-3 py-2.5">{{ __('10-Year Review Date') }}</th>
                        <th class="whitespace-nowrap px-3 py-2.5">{{ __('NAP / Memo Reference') }}</th>
                        <th class="whitespace-nowrap px-3 py-2.5 text-center">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($entries as $entry)
                        @php($rec = $entry['record'])
                        @php($meta = $entry['meta'])
                        @php($isDue = ($meta['status'] ?? '') === 'due')
                        <tr class="align-middle transition-colors hover:bg-slate-50" x-data="{ napRef: @js($meta['authorization_reference'] ?? '') }">
                            <td class="whitespace-nowrap px-3 py-2 font-bold text-slate-700">{{ $entry['category_label'] }}</td>
                            <td class="px-3 py-2">
                                <span class="font-semibold text-slate-900">
                                    {{ $rec->ta_number ?? $rec->title ?? $rec->filename ?? $rec->name ?? $rec->label ?? (isset($rec->firstname) ? trim($rec->firstname.' '.$rec->lastname) : ('Record #'.$rec->id)) }}
                                </span>
                                @if($meta['authorization_reference'])
                                    <div class="mt-0.5 text-[11px] text-slate-500">NAP Ref: {{ $meta['authorization_reference'] }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-slate-600">
                                {{ $rec->deleted_at ? \Carbon\Carbon::parse($rec->deleted_at)->format('M j, Y') : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <div class="font-semibold text-slate-800">{{ $meta['review_date']?->format('M j, Y') ?? '—' }}</div>
                                @if($isDue)
                                    <span class="text-[10px] font-bold uppercase text-red-600">{{ __('Past 10 Years') }}</span>
                                @elseif($meta['status'] === 'approaching')
                                    <span class="text-[10px] font-bold uppercase text-amber-600">{{ __('Approaching Review') }}</span>
                                @else
                                    <span class="text-[10px] text-slate-400">{{ __('10-Year Fixed') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <form method="POST" action="{{ route('archive.retention.update', ['category' => $entry['category'], 'record' => $rec->id]) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="authorization_reference" x-model="napRef" placeholder="NAP / Memo Ref" class="h-8 w-40 rounded-lg border-slate-300 text-xs">
                                    <button type="submit" class="h-8 rounded-lg bg-[#0038a8] px-3 text-[10px] font-bold uppercase text-white hover:bg-blue-900">{{ __('Save') }}</button>
                                </form>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-center">
                                @if($isDue)
                                    <form method="POST" action="{{ route('archive.retention.dispose', ['category' => $entry['category'], 'record' => $rec->id]) }}"
                                          onsubmit="if (!this.querySelector('[name=authorization_reference]').value.trim()) { alert('Please enter the NAP / Memo Reference first.'); return false; } return confirm('Permanently delete this record? This cannot be undone and will be logged with the NAP reference.');">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="authorization_reference" :value="napRef">
                                        <button type="submit" title="{{ __('Permanently delete') }}" aria-label="{{ __('Permanently delete record') }}" class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-red-600 transition hover:bg-red-50">
                                            <i class="fa-solid fa-trash text-xs" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @else
                                    <button type="button" disabled title="{{ __('Available after 10-year retention') }}" aria-label="{{ __('Delete unavailable until past 10-year retention') }}" class="inline-flex h-7 w-7 cursor-not-allowed items-center justify-center rounded-lg text-slate-300">
                                        <i class="fa-solid fa-trash text-xs" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-xs text-slate-500">
                                {{ $statusFilter === 'due' ? __('No archived records have passed the 10-year retention period yet.') : __('No archived records match the selected filters.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @include('partials.table-pagination', [
                'paginator' => $entries,
                'label' => __('archived records'),
                'perPageOptions' => [5, 10, 20, 50],
                'perPageSelectId' => 'archive_retention_per_page',
                'perPage' => $perPage,
            ])
        </div>
    </div>
</x-app-layout>
