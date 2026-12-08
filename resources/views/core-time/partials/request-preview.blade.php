        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap justify-between gap-3">
                <div><h2 class="text-base font-bold text-slate-900">{{ $record->employee?->firstname }} {{ $record->employee?->lastname }}</h2><p class="mt-1 text-sm text-slate-500">{{ $record->employee?->division ?: '—' }}</p></div>
                <span class="h-fit rounded-full px-3 py-1 text-xs font-semibold {{ $record->status === 'approved' ? 'bg-green-50 text-green-800' : ($record->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-800') }}">{{ ($canReview ?? false) && $record->status === 'pending' ? 'To Review' : ucfirst($record->status) }}@if($record->schedule_state)<span class="ml-2 text-xs font-medium {{ $record->schedule_state === 'Active' ? 'text-green-700' : 'text-slate-500' }}">{{ $record->schedule_state }}</span>@endif</span>
            </div>
            @include('core-time.partials.schedule', ['schedule' => $record->core_time_schedule, 'start' => $record->core_time_start_date, 'end' => $record->core_time_end_date])
            <div><h3 class="text-sm font-semibold">Employee note</h3><p class="mt-1 whitespace-pre-wrap text-sm text-slate-600">{{ $record->reason ?: '—' }}</p></div>
        </section>
        @if($record->reviewed_at && filled($record->remarks))
            <section aria-label="Approver remarks" class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                <h2 class="inline-block border-b-2 border-sky-100 pb-2 text-sm font-bold uppercase tracking-wider text-blue-800">Approver Remarks</h2>
                <div class="mt-5 max-w-md rounded-2xl border border-slate-100 bg-slate-50 p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-slate-400">HR / Admin</h3>
                    <p class="mt-3 whitespace-pre-wrap text-sm text-slate-700">{{ $record->remarks ?: 'No remarks.' }}</p>
                    <p class="mt-4 text-xs text-slate-500">{{ $record->reviewer?->display_name ?? 'HR' }} · {{ $record->reviewed_at->format('M d, Y h:i A') }}</p>
                </div>
            </section>
        @endif
        @if($canReview && $record->status === 'pending')
            <form method="POST" action="{{ route('hr.core-time.review', $record) }}" class="rounded-xl border border-slate-200 bg-white p-4" x-data="{ decision: 'approved' }">
                @csrf @method('PATCH')
                @if($fromEmployee ?? false)<input type="hidden" name="from_employee" value="1">@endif
                
                <textarea data-review-remarks hidden id="core-time-remarks" name="remarks" maxlength="2000" rows="3" :required="decision === 'rejected'" class="mt-2 block w-full rounded-lg border-slate-300 text-sm">{{ old('remarks') }}</textarea>
                <div class="mt-3 flex justify-end gap-3">
                    <button data-review-action="reject" name="status" value="rejected" @click="decision = 'rejected'" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm font-bold text-red-700">Reject</button>
                    <button data-review-action="approve" name="status" value="approved" @click="decision = 'approved'" class="rounded-lg bg-blue-800 px-4 py-2 text-sm font-bold text-white">Approve</button>
                </div>
            </form>
        @elseif(!$canReview && $record->status === 'pending')
            <a href="{{ route('core-time.index', ['edit' => $record->id]) }}" class="inline-flex rounded-lg border border-blue-200 bg-white px-4 py-2 text-sm font-semibold text-blue-800">Edit pending request</a>
        @endif

<x-rejection-dialog />
