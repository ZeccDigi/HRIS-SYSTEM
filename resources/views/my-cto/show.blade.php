<x-app-layout>
    <x-slot name="title">{{ __('CTO Request Details') }}</x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            @php
                $role = strtolower(auth()->user()->role ?? '');
                $isApprover = in_array($role, ['admin', 'hrstaff', 'hr staff', 'chief', 'regionaldirector'], true);
                $isHR = in_array($role, ['admin', 'hrstaff', 'hr staff'], true);
                $isChief = $role === 'chief';
                $isRegionalDirector = $role === 'regionaldirector';

                $trackedEmployee = trim(($ctoRequest->employee?->firstname ?? '') . ' ' . ($ctoRequest->employee?->lastname ?? ''));
                $trackedCtoPayload = [
                    'id' => (string) $ctoRequest->id,
                    'title' => $isApprover ? $trackedEmployee : (string) $ctoRequest->type_label,
                    'employee' => $trackedEmployee,
                    'type' => (string) $ctoRequest->type_label,
                    'stages' => [
                        ['label' => 'Human Resource', 'status' => $ctoRequest->hrstaff_status ?: 'pending'],
                        ['label' => 'Chief', 'status' => $ctoRequest->chief_status ?: 'pending'],
                        ['label' => 'Regional Director', 'status' => $ctoRequest->rd_status ?: 'pending'],
                    ],
                ];

                $isMyTurn = false;
                $waitingMessage = '';

                if ($ctoRequest->status === 'pending') {
                    if ($isHR && $ctoRequest->hrstaff_status === 'pending') {
                        $isMyTurn = true;
                    } elseif ($isChief && $ctoRequest->chief_status === 'pending') {
                        if ($ctoRequest->hrstaff_status === 'approved') {
                            $isMyTurn = true;
                        } else {
                            $waitingMessage = 'Waiting for HR verification.';
                        }
                    } elseif ($isRegionalDirector && $ctoRequest->rd_status === 'pending') {
                        if ($ctoRequest->chief_status === 'approved') {
                            $isMyTurn = true;
                        } else {
                            $waitingMessage = 'Waiting for Chief approval.';
                        }
                    }
                }
            @endphp

            <div class="mb-5 flex items-center justify-between gap-3">
                <x-page-action href="{{ $isApprover ? route('hr.cto.index') : route('my-cto.index') }}" />
                @if($ctoRequest->canBeEditedBy(auth()->user()->employee))
                    <x-page-action href="{{ route('my-cto.edit', $ctoRequest) }}" kind="edit" class="ml-auto" />
                @endif
                @if($ctoRequest->type !== 'earn' || $ctoRequest->status === 'approved')
                    <a href="{{ route('my-cto.print', $ctoRequest) }}" target="_blank" rel="noopener" data-no-transition class="inline-flex h-9 items-center justify-center rounded-xl bg-indigo-600 px-4 text-xs font-bold text-white shadow-sm transition hover:bg-indigo-700">
                        {{ $ctoRequest->type === 'earn' ? __('Print COC Certificate') : __('Print CTO') }}
                    </a>
                @endif
            </div>

            @if($ctoRequest->credit_source !== 'hr_direct')
                <x-approval-tracker :payload="$trackedCtoPayload" event="cto-selected" empty="No CTO request to track yet." compact />
            @endif
            @if($ctoRequest->type === 'earn')
                <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-bold text-slate-900">{{ $ctoRequest->credit_source === 'hr_direct' ? __('HR COC Credit Addition') : __('COC Earning Record') }}</h2>
                        <span class="rounded-full px-3 py-1 text-xs font-bold uppercase {{ $ctoRequest->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($ctoRequest->status === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ $ctoRequest->status === 'pending' && strtolower(auth()->user()->role ?? '') !== 'employee' ? 'To Review' : ucfirst($ctoRequest->status) }}</span>
                    </div>
                    <dl class="mt-4 grid grid-cols-1 gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 text-sm sm:grid-cols-3">
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('Reference') }}</dt><dd class="mt-1 font-semibold">{{ $ctoRequest->reference }}</dd></div>
                        @php
                            $filer = $ctoRequest->recordedBy?->employee ?? ($ctoRequest->credit_source !== 'hr_direct' ? $ctoRequest->employee : null);
                            $filerName = $filer ? trim(collect([$filer->firstname, $filer->middlename, $filer->lastname, $filer->suffix])->filter()->implode(' ')) : ($ctoRequest->recordedBy?->name ?? '—');
                        @endphp
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('Filed By') }}</dt><dd class="mt-1 break-words">{{ $filerName }}@if($filer?->position)<span class="mt-0.5 block text-xs text-slate-500">{{ $filer->position }}</span>@endif</dd></div>
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('Date Filed') }}</dt><dd class="mt-1">{{ $ctoRequest->created_at?->format('M d, Y') }}</dd></div>
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('Authorized Overtime Date') }}</dt><dd class="mt-1">{{ $ctoRequest->date_start?->format('M d, Y') }}</dd></div>
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('Hours Rendered') }}</dt><dd class="mt-1 font-semibold">{{ number_format((float) ($ctoRequest->rendered_hours ?? $ctoRequest->hours), 2) }} {{ __('hours') }}</dd></div>
                        <div class="min-w-0 bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ __('COC Credits') }}</dt><dd class="mt-1 font-semibold">{{ number_format((float) $ctoRequest->hours, 2) }} {{ __('hours') }}</dd></div>
                    </dl>
                </section>
            @endif

            {{-- CTO form preview --}}
            <section class="mt-8 rounded-[2rem] border border-gray-100 bg-white p-3 shadow-sm sm:p-5">
                @if($ctoRequest->type === 'earn')
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 px-2 text-sm">
                        <h2 class="font-bold text-slate-900">{{ __('Certificate of COC Earned') }}</h2>
                        <span class="text-xs text-slate-500">{{ $ctoRequest->status === 'approved' ? ($ctoRequest->issued_on && $ctoRequest->issued_on->isFuture() ? __('Monthly preview — scheduled for issue at month-end') : __('Issued')) : ($ctoRequest->status === 'rejected' ? __('Not issued — request rejected') : __('Preview — awaiting final approval')) }}</span>
                    </div>
                    @if($ctoRequest->status === 'approved')
                        <dl class="mb-4 grid grid-cols-3 gap-3 px-2 text-xs text-slate-600">
                            <div>{{ __('Date Issued') }}<dd class="mt-1 font-semibold">{{ $ctoRequest->issued_on?->format('M d, Y') ?? '—' }}</dd></div>
                            <div>{{ __('Valid Until') }}<dd class="mt-1 font-semibold">{{ $ctoRequest->valid_until?->format('M d, Y') ?? '—' }}</dd></div>
                            <div>{{ __('Monthly Certificate Remaining Hours') }}<dd class="mt-1 font-semibold">{{ $ctoRequest->grant_remaining !== null ? number_format(app(\App\Services\CocCertificateService::class)->data($ctoRequest)['remaining'], 2) : '—' }}</dd></div>
                        </dl>
                    @endif
                @endif
                <div class="mx-auto w-full max-w-[1100px] overflow-hidden rounded-2xl border border-gray-200 bg-white">
                    <iframe
                        id="ctoPreviewFrame"
                        src="{{ route('my-cto.print', [
                            'ctoRequest' => $ctoRequest->id,
                            'preview' => 1
                        ]) }}"
                        class="block w-full border-0 bg-white"
                        style="height: 1px;"
                        scrolling="no"
                        title="{{ __('CTO form print preview') }}"
                    ></iframe>
                </div>
            </section>

            {{-- Supporting attachment below the certificate preview. --}}
            @if($ctoRequest->type === 'use' && filled($ctoRequest->purpose))
                <section class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Purpose / Reason') }}</h2>
                    <p class="mt-2 whitespace-pre-line break-words text-sm text-slate-600">{{ $ctoRequest->purpose }}</p>
                </section>
            @endif
            @php($ctoAttachments = $ctoRequest->allAttachments())
            @foreach($ctoAttachments as $ctoAttachment)
                <x-supporting-document :path="$ctoAttachment['path']" :original-name="$ctoAttachment['name']" />
            @endforeach

            @if($ctoRequest->type === 'earn' && count($ctoAttachments) === 0)
                <p class="mt-4 px-2 text-xs text-slate-500">{{ __('No supporting attachment provided.') }}</p>
            @endif

            {{-- Review action appears only to the current approver. --}}
            @if($isMyTurn)
            <section class="mt-6 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-7">
                @if($isMyTurn)
                    <div class="mb-6 flex flex-col gap-3 border-b border-gray-100 pb-5 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-[0.18em] text-indigo-500">
                                {{ __('Current Review Stage') }}
                            </p>

                            <h3 class="mt-1 text-xl font-black text-gray-900">
                                {{ $isHR
                                    ? __('Verify CTO Request')
                                    : __('Review CTO Request') }}
                            </h3>
                        </div>

                        <div class="inline-flex shrink-0 items-center gap-2 rounded-full bg-orange-50 px-3 py-2">
                            <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-orange-400"></span>

                            <span class="text-[10px] font-black uppercase tracking-widest text-orange-600">
                                {{ __('To Review') }}
                            </span>
                        </div>
                    </div>

                    <form
                        id="ctoStatusForm"
                        action="{{ route('cto.update-status', $ctoRequest->id) }}"
                        method="POST"
                    >
                        @csrf
                        @method('PUT')

                        {{-- Remarks --}}
                        <div>


                            <textarea data-review-remarks hidden
                                id="cto_remarks"
                                name="remarks"
                                rows="4"
                                placeholder="{{ __('Enter remarks or notes here...') }}"
                                class="block w-full resize-y rounded-2xl border-gray-300 bg-gray-50 text-sm text-gray-800 shadow-sm transition focus:border-indigo-500 focus:bg-white focus:ring-indigo-500"
                            ></textarea>

                            <div class="mt-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">


                                <span
                                    id="ctoRemarksError"
                                    class="hidden text-xs font-semibold text-red-600"
                                ></span>
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            @if($isHR)
                                <button data-review-action="return"
                                    type="submit"
                                    id="ctoReturnButton"
                                    name="status"
                                    value="returned"
                                    class="inline-flex min-w-44 items-center justify-center rounded-xl border border-red-300 bg-white px-6 py-3 text-xs font-black uppercase tracking-widest text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-2"
                                >
                                    <i class="fa-solid fa-arrow-rotate-left mr-2"></i>
                                    {{ __('Return') }}
                                </button>
                            @else
                                <button data-review-action="reject"
                                    type="submit"
                                    id="ctoRejectButton"
                                    name="status"
                                    value="rejected"
                                    class="inline-flex min-w-44 items-center justify-center rounded-xl border border-red-300 bg-white px-6 py-3 text-xs font-black uppercase tracking-widest text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-2"
                                >
                                    <i class="fa-solid fa-xmark mr-2"></i>
                                    {{ __('Reject Request') }}
                                </button>
                            @endif

                            <button data-review-action="approve"
                                type="submit"
                                id="ctoApproveButton"
                                name="status"
                                value="approved"
                                class="inline-flex min-w-44 items-center justify-center rounded-xl bg-indigo-600 px-6 py-3 text-xs font-black uppercase tracking-widest text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                            >
                                <i class="fa-solid fa-check mr-2"></i>

                                {{ $isHR
                                    ? __('Verify Request')
                                    : __('Approve Request') }}
                            </button>
                        </div>
                    </form>

                    <div
                        id="ctoDecisionModal"
                        class="fixed inset-0 z-[100000] hidden items-center justify-center p-4"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="ctoDecisionModalTitle"
                    >
                        <div
                            id="ctoDecisionModalBackdrop"
                            class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"
                        ></div>

                        <div class="relative z-10 w-full max-w-xs overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                            <div class="px-5 py-6 text-center">
                                <h2
                                    id="ctoDecisionModalTitle"
                                    class="text-base font-black text-slate-900"
                                ></h2>
                            </div>

                            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3 sm:flex-row sm:justify-between">
                                <button
                                    type="button"
                                    id="ctoDecisionCancelButton"
                                    class="inline-flex items-center justify-center rounded-lg border border-orange-300 bg-white px-3 py-2 text-[11px] font-black uppercase tracking-widest text-orange-600 transition hover:bg-orange-50"
                                >
                                    {{ __('Cancel') }}
                                </button>

                                <button
                                    type="button"
                                    id="ctoDecisionConfirmButton"
                                    class="inline-flex items-center justify-center rounded-lg bg-blue-900 px-3 py-2 text-[11px] font-black uppercase tracking-widest text-white transition hover:bg-blue-800"
                                ></button>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-start gap-4">
                            <div class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                                <i class="fa-solid fa-lock"></i>
                            </div>

                            <div>
                                <h3 class="text-sm font-black uppercase tracking-widest text-gray-700">
                                    {{ __('Review Action Unavailable') }}
                                </h3>

                                @php($rawCtoStatus = strtolower((string) $ctoRequest->status))
                                <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-500">
                                    @if($rawCtoStatus === 'expired')
                                        {{ __('This CTO request has expired because its covered dates have already passed without final approval.') }}
                                    @elseif($rawCtoStatus === 'cancelled')
                                        {{ __('This CTO request has been cancelled.') }}
                                    @elseif($waitingMessage)
                                        {{ $waitingMessage }}
                                    @else
                                        {{ __('This CTO request has already been processed or is currently assigned to another approval stage.') }}
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="inline-flex shrink-0 items-center gap-2 rounded-full px-3 py-2
                            {{ in_array($rawCtoStatus, ['expired', 'cancelled'], true) ? 'bg-slate-100' : ($waitingMessage ? 'bg-yellow-50' : 'bg-green-50') }}">
                            @if($rawCtoStatus === 'expired')
                                <span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>

                                <span class="text-[10px] font-black uppercase tracking-widest text-slate-600">
                                    {{ __('Expired') }}
                                </span>
                            @elseif($rawCtoStatus === 'cancelled')
                                <span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>

                                <span class="text-[10px] font-black uppercase tracking-widest text-slate-600">
                                    {{ __('Cancelled') }}
                                </span>
                            @elseif($waitingMessage)
                                <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-yellow-400"></span>

                                <span class="text-[10px] font-black uppercase tracking-widest text-yellow-600">
                                    {{ __('In Progress') }}
                                </span>
                            @else
                                <span class="h-2.5 w-2.5 rounded-full bg-green-500"></span>

                                <span class="text-[10px] font-black uppercase tracking-widest text-green-600">
                                    {{ __('CTO Request Processed') }}
                                </span>
                            @endif
                        </div>
                    </div>
                @endif
            </section>
            @endif

            <x-approver-remarks :reviews="[
                ['label' => __('HR Staff'), 'comment' => $ctoRequest->hrstaff_remarks],
                ['label' => __('Chief'), 'comment' => $ctoRequest->chief_remarks],
                ['label' => __('Regional Director'), 'comment' => $ctoRequest->rd_remarks],
            ]" />
        </div>
    </div>

    <script>
        function printCtoForm() {
            const previewIframe = document.getElementById('ctoPreviewFrame');

            if (!previewIframe) {
                alert('CTO form preview was not found.');
                return;
            }

            try {
                const previewWindow = previewIframe.contentWindow;

                if (!previewWindow) {
                    alert('CTO form preview is not ready yet.');
                    return;
                }

                previewWindow.focus();
                previewWindow.print();
            } catch (error) {
                console.error('Unable to print the CTO form:', error);
                alert('Unable to open the print dialog. Please refresh the page and try again.');
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            const iframe = document.getElementById('ctoPreviewFrame');
            const form = document.getElementById('ctoStatusForm');
            const remarksField = document.getElementById('cto_remarks');
            const errorSpan = document.getElementById('ctoRemarksError');
            const approveButton = document.getElementById('ctoApproveButton');
            const rejectButton = document.getElementById('ctoRejectButton');
            const decisionModal = document.getElementById('ctoDecisionModal');
            const decisionBackdrop = document.getElementById('ctoDecisionModalBackdrop');
            const decisionTitle = document.getElementById('ctoDecisionModalTitle');
            const decisionConfirmButton = document.getElementById('ctoDecisionConfirmButton');
            const decisionCancelButton = document.getElementById('ctoDecisionCancelButton');
            let confirmedAction = null;
            let pendingButton = null;

            function resizeCtoPreview() {
                if (!iframe) {
                    return;
                }

                try {
                    const iframeDocument =
                        iframe.contentDocument ||
                        iframe.contentWindow?.document;

                    if (!iframeDocument) {
                        return;
                    }

                    const html = iframeDocument.documentElement;
                    const body = iframeDocument.body;
                    const paper = iframeDocument.getElementById('cto-preview-sheet');

                    if (html) {
                        html.style.overflow = 'hidden';
                    }

                    if (body) {
                        body.style.overflow = 'hidden';
                        body.style.margin = '0';
                    }

                    const fullHeight = Math.ceil(
                        paper?.getBoundingClientRect().height ||
                        body?.scrollHeight ||
                        html?.scrollHeight ||
                        0
                    );

                    iframe.style.height = `${fullHeight + 2}px`;
                } catch (error) {
                    console.warn(
                        'Unable to resize the CTO preview.',
                        error
                    );
                }
            }

            iframe?.addEventListener('load', function () {
                resizeCtoPreview();

                setTimeout(resizeCtoPreview, 300);
                setTimeout(resizeCtoPreview, 800);
                setTimeout(resizeCtoPreview, 1500);
            });

            window.addEventListener(
                'resize',
                resizeCtoPreview
            );

            remarksField?.addEventListener('input', function () {
                remarksField.classList.remove(
                    'ring-2',
                    'ring-red-500',
                    'border-red-500'
                );

                if (errorSpan) {
                    errorSpan.classList.add('hidden');
                    errorSpan.textContent = '';
                }
            });

            form?.addEventListener('submit', function (event) {
                const action = event.submitter?.value;
                const remarks = remarksField?.value.trim() || '';

                if (['rejected', 'returned'].includes(action) && !remarks) {
                    event.preventDefault();

                    remarksField?.classList.add(
                        'ring-2',
                        'ring-red-500',
                        'border-red-500'
                    );

                    if (errorSpan) {
                        errorSpan.textContent =
                            action === 'returned' ? 'Remarks are required when returning this request.' : 'Remarks are required when rejecting this request.';
                        errorSpan.classList.remove('hidden');
                    }

                    remarksField?.focus();
                    return;
                }

                if (action === 'approved' && confirmedAction !== action) {
                    event.preventDefault();
                    pendingButton = action === 'approved' ? approveButton : rejectButton;
                    openDecisionModal(action);
                }
            });

            function openDecisionModal(action) {
                if (!decisionModal) {
                    confirmedAction = action;
                    form?.requestSubmit(pendingButton);
                    return;
                }

                if (decisionTitle) {
                    decisionTitle.textContent = action === 'approved'
                        ? 'Approve this CTO request?'
                        : 'Reject this CTO request?';
                }

                if (decisionConfirmButton) {
                    decisionConfirmButton.textContent = action === 'approved'
                        ? 'Approve'
                        : 'Reject';
                }

                decisionModal.classList.remove('hidden');
                decisionModal.classList.add('flex');
                document.documentElement.classList.add('overflow-hidden');
                document.body.classList.add('overflow-hidden');
            }

            function closeDecisionModal() {
                decisionModal?.classList.add('hidden');
                decisionModal?.classList.remove('flex');
                pendingButton = null;
                document.documentElement.classList.remove('overflow-hidden');
                document.body.classList.remove('overflow-hidden');
            }

            decisionConfirmButton?.addEventListener('click', function () {
                const action = pendingButton?.value;

                if (!action) {
                    closeDecisionModal();
                    return;
                }

                confirmedAction = action;
                closeDecisionModal();
                form?.requestSubmit(action === 'approved' ? approveButton : rejectButton);
            });

            decisionCancelButton?.addEventListener('click', closeDecisionModal);
            decisionBackdrop?.addEventListener('click', closeDecisionModal);

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeDecisionModal();
                }
            });
        });
    </script>
</x-app-layout>

<x-rejection-dialog />
