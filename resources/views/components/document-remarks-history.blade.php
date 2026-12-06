@props(['histories' => collect(), 'title' => 'Remarks History'])

@if($histories->isNotEmpty())
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm print:hidden">
        <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
            <h3 class="text-xs font-black uppercase tracking-widest text-slate-700">{{ __($title) }}</h3>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">{{ $histories->count() }}</span>
        </div>

        <div class="space-y-3">
            @foreach($histories as $entry)
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            @if($entry->section_name)
                                <span class="text-xs font-bold text-slate-800">{{ $entry->section_name }}</span>
                            @endif
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $entry->action === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                                {{ $entry->action === 'returned' ? 'Returned' : ucfirst($entry->action) }}
                            </span>
                            @if($entry->record_year)
                                <span class="text-[11px] font-semibold text-slate-500">{{ $entry->record_year }}</span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-500">
                            {{ $entry->reviewer?->display_name ?? 'HR' }} · {{ $entry->created_at?->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                        </span>
                    </div>
                    <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $entry->remarks }}</p>
                </div>
            @endforeach
        </div>
    </section>
@endif
