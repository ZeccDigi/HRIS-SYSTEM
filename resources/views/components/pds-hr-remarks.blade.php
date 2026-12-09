@props(['reviews' => []])
@php
    $entries = collect($reviews)->map(function ($review) {
        $status = strtolower((string) data_get($review, 'status', ''));
        if ($status === 'approved') {
            return null;
        }
        $remark = \App\Support\ApproverRemark::visible(data_get($review, 'remarks'));
        if (! $remark) {
            return null;
        }
        return [
            'section' => data_get($review, 'section_name') ?: '—',
            'status' => $status === 'rejected' ? 'Returned' : ($status === 'pending' ? 'To Review' : ucfirst($status ?: 'Reviewed')),
            'raw_status' => $status,
            'remarks' => $remark,
            'updated' => data_get($review, 'updated_at'),
        ];
    })->filter()->values();
@endphp
@if($entries->isNotEmpty())
    <section data-pds-hr-remarks class="mt-6 rounded-xl border border-amber-200 bg-amber-50/70 p-5 print:hidden">
        <div class="mb-3 flex items-center justify-between">
            <h3 class="text-xs font-black uppercase tracking-widest text-amber-900">HR Remarks</h3>
            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-900">{{ $entries->count() }}</span>
        </div>
        <div class="space-y-3">
            @foreach($entries as $entry)
                @php($updatedTime = $entry['updated'] ? \Illuminate\Support\Carbon::parse($entry['updated'])->timezone('Asia/Manila') : null)
                <div class="rounded-xl border border-amber-200 bg-white p-3.5 shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-bold text-slate-800">{{ $entry['section'] }}</span>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $entry['raw_status'] === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                {{ $entry['status'] }}
                            </span>
                        </div>
                        <span class="text-[11px] text-slate-500">
                            {{ $updatedTime?->format('M d, Y') ?? '—' }} · {{ $updatedTime?->format('h:i A') ?? '—' }}
                        </span>
                    </div>
                    <p class="mt-2 whitespace-pre-line break-words text-sm text-amber-950">{{ $entry['remarks'] }}</p>
                </div>
            @endforeach
        </div>
    </section>
@endif
