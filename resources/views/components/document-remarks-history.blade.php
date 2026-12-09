@props(['histories' => collect(), 'title' => 'Remarks History', 'embedded' => false])

@php($hasSection = $histories->contains(fn ($entry) => filled($entry->section_name)) || str_contains(strtolower((string) $title), 'pds'))
@if($embedded)
    <div class="overflow-x-auto rounded-xl border border-slate-200">
@else
<section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm print:hidden">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
        <h3 class="text-xs font-black uppercase tracking-widest text-slate-700">{{ __($title) }}</h3>
        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">{{ $histories->count() }}</span>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
@endif
        <table class="w-full divide-y divide-slate-200 text-left">
            <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-3 py-2.5">Date</th>
                    <th class="px-3 py-2.5">Time</th>
                    @if($hasSection)
                        <th class="px-3 py-2.5">Section</th>
                    @endif
                    <th class="px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5">Year</th>
                    <th class="px-3 py-2.5">Remarks</th>
                    <th class="px-3 py-2.5">Reviewed By</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white text-xs text-slate-700">
                @forelse($histories as $entry)
                    @php($entryTime = $entry->created_at?->timezone('Asia/Manila'))
                    <tr class="hover:bg-slate-50/70">
                        <td class="whitespace-nowrap px-3 py-2.5 text-slate-500">
                            {{ $entryTime?->format('M d, Y') ?? '—' }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-slate-500">
                            {{ $entryTime?->format('h:i A') ?? '—' }}
                        </td>
                        @if($hasSection)
                            <td class="whitespace-nowrap px-3 py-2.5 font-semibold text-slate-800">
                                {{ $entry->section_name ?: '—' }}
                            </td>
                        @endif
                        <td class="whitespace-nowrap px-3 py-2.5">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $entry->action === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                                {{ $entry->action === 'returned' ? 'Returned' : ucfirst($entry->action) }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5 font-semibold text-slate-600">
                            {{ $entry->record_year ?: '—' }}
                        </td>
                        <td class="whitespace-pre-line px-3 py-2.5 text-slate-700">
                            {{ $entry->remarks }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-slate-600">
                            {{ $entry->reviewer?->display_name ?? 'HR' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $hasSection ? 7 : 6 }}" class="px-3 py-6 text-center text-xs text-slate-400">
                            No remarks history yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@unless($embedded)
</section>
@endunless
