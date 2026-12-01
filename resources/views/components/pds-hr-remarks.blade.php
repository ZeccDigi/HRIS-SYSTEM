@props(['reviews' => []])
@php
    $comments = collect($reviews)->map(fn ($review) => \App\Support\ApproverRemark::visible(data_get($review, 'remarks')))->filter()->unique();
@endphp
@if($comments->isNotEmpty())
    <section data-pds-hr-remarks class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-5 print:hidden">
        <h3 class="text-sm font-bold uppercase tracking-wider text-amber-900">HR Remarks</h3>
        @foreach($comments as $comment)<p class="mt-2 whitespace-pre-line break-words text-sm text-amber-900">{{ $comment }}</p>@endforeach
    </section>
@endif
