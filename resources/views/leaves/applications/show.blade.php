<x-app-layout>
    <x-slot name="title">{{ __('Review Leave Application') }}</x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            @php
                $backRoute = $leaveApplication->status === 'pending'
                    ? route('leave-applications.index')
                    : route('leave-applications.all');

                $trackedLeavePayload = [
                    'id' => (string) $leaveApplication->id,
                    'title' => (string) \Illuminate\Support\Str::of($leaveApplication->leaveType?->name ?? 'Leave')->replaceMatches('/\s+Leave\b/i', '')->trim(),
                    'type' => (string) \Illuminate\Support\Str::of($leaveApplication->leaveType?->name ?? 'Leave')->replaceMatches('/\s+Leave\b/i', '')->trim(),
                    'employee' => trim(($leaveApplication->employee?->firstname ?? '') . ' ' . ($leaveApplication->employee?->lastname ?? '')),
                    'stages' => [
                        ['label' => 'HR', 'status' => $leaveApplication->hrstaff_status ?: 'pending'],
                        ['label' => 'Chief', 'status' => $leaveApplication->chief_status ?: 'pending'],
                        ['label' => 'Regional Director', 'status' => $leaveApplication->rd_status ?: 'pending'],
                    ],
                ];

                $role = strtolower(auth()->user()->role ?? '');
                $isChief = $role === 'chief';
                $isHR = $role === 'hrstaff';
                $isDirector = in_array($role, ['regional director', 'regionaldirector', 'director'], true);

                $isMyTurn = false;
                $waitingMessage = '';
                $hrPending = in_array($leaveApplication->hrstaff_status, [null, 'pending'], true) && $leaveApplication->approved_by_hrstaff === null;
                $chiefPending = in_array($leaveApplication->chief_status, [null, 'pending'], true) && $leaveApplication->approved_by_chief === null;
                $rdPending = in_array($leaveApplication->rd_status, [null, 'pending'], true) && $leaveApplication->approved_by_regionaldirector === null;

                if ($leaveApplication->status === 'pending') {
                    if ($isHR && $hrPending && $chiefPending && $rdPending) {
                        $isMyTurn = true;
                    } elseif ($isChief && $chiefPending && $rdPending) {
                        if ($leaveApplication->hrstaff_status === 'approved') {
                            $isMyTurn = true;
                        } else {
                            $waitingMessage = 'Waiting for HR Admin verification.';
                        }
                    } elseif ($isDirector && $rdPending) {
                        if ($leaveApplication->hrstaff_status === 'approved' && $leaveApplication->chief_status === 'approved') {
                            $isMyTurn = true;
                        } else {
                            $waitingMessage = $leaveApplication->hrstaff_status === 'approved' ? 'Waiting for Chief approval.' : 'Waiting for HR verification.';
                        }
                    }
                }
            @endphp

            <div class="mb-5 flex items-center justify-between gap-3">
                <x-page-action href="{{ $backRoute }}" />
                <button type="button" onclick="printLeaveForm()" class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-700">
                    {{ __('Print Leave Form') }}
                </button>
            </div>

            <x-approval-tracker :payload="$trackedLeavePayload" event="leave-selected" empty="No leave approval process to track yet." compact />

            @include('leaves._monetization-summary', ['leaveRequest' => $leaveApplication])
            {{-- Full Leave Form Preview --}}
            <section class="mt-6 overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm">
                <div class="bg-slate-100 px-3 pb-3 pt-6 sm:px-5 sm:pb-5 sm:pt-8">
                    <div class="mx-auto w-full max-w-[1100px] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <iframe
                            id="leaveFormPreview"
                            src="{{ route('leave-applications.print', [
                                'leaveApplication' => $leaveApplication->id,
                                'preview' => 1
                            ]) }}"
                            class="block w-full border-0 bg-white"
                            style="height: 1300px;"
                            scrolling="no"
                            title="{{ __('Leave form print preview') }}"
                        ></iframe>
                    </div>
                </div>
            </section>

            @include('leaves._attachment-preview', ['leaveRequest' => $leaveApplication])

            {{-- Review Action Below Form --}}
            <section class="mt-6 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-7">
                @if($isMyTurn)
                    @php
                        $currentLeaveBalance = (float) ($leaveCredit?->balance ?? 0);
                        $creditLeaveTypeName = $creditLeaveType?->name ?? $leaveApplication->leaveType?->name ?? __('Leave');
                    @endphp
                    <div class="mb-6 flex flex-col gap-3 border-b border-gray-100 pb-5 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-[0.18em] text-indigo-500">
                                {{ __('To Review') }}
                            </p>

                            <h3 class="mt-1 text-xl font-black text-gray-900">
                                {{ $isHR
                                    ? __('Verify Leave Application')
                                    : __('Review Leave Application') }}
                            </h3>
                        </div>

                        <div class="inline-flex shrink-0 items-center gap-2 rounded-full border border-emerald-100 bg-emerald-50 px-3 py-2 text-emerald-700">
                            <span class="text-[10px] font-black uppercase tracking-widest">
                                {{ __('Current credits:') }}
                            </span>
                            <span class="text-xs font-black">
                                {{ number_format($currentLeaveBalance, 3) }}
                                {{ \Illuminate\Support\Str::plural('day', $currentLeaveBalance) }}
                            </span>
                        </div>
                    </div>

                    <form
                        action="{{ route('leave-applications.update', $leaveApplication->id) }}"
                        id="leaveStatusForm"
                        method="POST"
                    >
                        @csrf
                        @method('PUT')

                        @if($leaveApplication->is_monetization && $isHR)
                            <label class="mb-4 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-slate-700">
                                <input type="checkbox" name="monetization_verified" value="1" required class="mt-1">
                                <span>I verified the highest monthly salary received, available credits, supporting documents, and availability of funds for this monetization.</span>
                            </label>
                            <x-input-error :messages="$errors->get('monetization_verified')" />
                        @endif
                        <x-input-error :messages="$errors->get('monetization')" />
                        <x-input-error :messages="$errors->get('monetization_days')" />

                        {{-- Remarks --}}
                        <div>


                            <textarea data-review-remarks hidden
                                id="leaveRemarks"
                                name="remarks"
                                rows="4"
                                placeholder="{{ __('Enter remarks or notes here...') }}"
                                class="block w-full resize-y rounded-2xl border-gray-300 bg-gray-50 text-sm text-gray-800 shadow-sm transition focus:border-indigo-500 focus:bg-white focus:ring-indigo-500"
                            ></textarea>

                            <div class="mt-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                @unless($isHR)

                                @endunless

                                <span
                                    id="leaveRemarksError"
                                    class="hidden text-xs font-semibold text-red-600"
                                ></span>
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            @if($isHR)
                                <button data-review-action="return"
                                    type="submit"
                                    id="leaveReturnButton"
                                    name="status"
                                    value="returned"
                                    class="inline-flex min-w-44 items-center justify-center rounded-xl border border-red-300 bg-white px-6 py-3 text-xs font-black uppercase tracking-widest text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-2"
                                >
                                    <i class="fa-solid fa-arrow-rotate-left mr-2"></i>
                                    {{ __('Return') }}
                                </button>
                            @endif
                            @unless($isHR)
                                <button data-review-action="reject"
                                    type="submit"
                                    id="leaveRejectButton"
                                    name="status"
                                    value="rejected"
                                    class="inline-flex min-w-44 items-center justify-center rounded-xl border border-red-300 bg-white px-6 py-3 text-xs font-black uppercase tracking-widest text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-2"
                                >
                                    <i class="fa-solid fa-xmark mr-2"></i>
                                    {{ __('Reject Request') }}
                                </button>
                            @endunless

                            <button data-review-action="approve"
                                type="submit"
                                id="leaveApproveButton"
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
                        id="leaveDecisionModal"
                        class="fixed inset-0 z-[100000] hidden items-center justify-center p-4"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="leaveDecisionModalTitle"
                    >
                        <div
                            id="leaveDecisionModalBackdrop"
                            class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"
                        ></div>

                        <div class="relative z-10 w-full max-w-xs overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                            <div class="px-5 py-6 text-center">
                                <h2
                                    id="leaveDecisionModalTitle"
                                    class="text-base font-black text-slate-900"
                                ></h2>
                            </div>

                            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3 sm:flex-row sm:justify-between">
                                <button
                                    type="button"
                                    id="leaveDecisionCancelButton"
                                    class="inline-flex items-center justify-center rounded-lg border border-orange-300 bg-white px-3 py-2 text-[11px] font-black uppercase tracking-widest text-orange-600 transition hover:bg-orange-50"
                                >
                                    {{ __('Cancel') }}
                                </button>

                                <button
                                    type="button"
                                    id="leaveDecisionConfirmButton"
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

                                @php($rawLeaveStatus = strtolower((string) $leaveApplication->status))
                                <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-500">
                                    @if($rawLeaveStatus === 'expired')
                                        {{ __('This application has expired because its covered leave dates have already passed without final approval.') }}
                                    @elseif($rawLeaveStatus === 'cancelled')
                                        {{ __('This application has been cancelled.') }}
                                    @elseif($waitingMessage)
                                        {{ $waitingMessage }}
                                    @else
                                        {{ __('This application has already been processed or is currently assigned to another approval stage.') }}
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="inline-flex shrink-0 items-center gap-2 rounded-full px-3 py-2
                            {{ in_array($rawLeaveStatus, ['expired', 'cancelled'], true) ? 'bg-slate-100' : ($waitingMessage ? 'bg-yellow-50' : 'bg-green-50') }}">
                            @if($rawLeaveStatus === 'expired')
                                <span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>

                                <span class="text-[10px] font-black uppercase tracking-widest text-slate-600">
                                    {{ __('Expired') }}
                                </span>
                            @elseif($rawLeaveStatus === 'cancelled')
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
                                    {{ __('Application Processed') }}
                                </span>
                            @endif
                        </div>
                    </div>
                @endif
            </section>

            <x-approver-remarks :reviews="[
                ['label' => __('HR Staff'), 'comment' => $leaveApplication->hrstaff_remarks],
                ['label' => __('Chief'), 'comment' => $leaveApplication->chief_remarks],
                ['label' => __('Regional Director'), 'comment' => $leaveApplication->rd_remarks],
            ]" />
            </div>
        </div>
    </div>

    <script>
        function printLeaveForm() {
            const previewIframe = document.getElementById('leaveFormPreview');

            if (!previewIframe) {
                alert('Leave form preview was not found.');
                return;
            }

            try {
                const previewWindow = previewIframe.contentWindow;

                if (!previewWindow) {
                    alert('Leave form preview is not ready yet.');
                    return;
                }

                previewWindow.focus();
                previewWindow.print();
            } catch (error) {
                console.error('Unable to print the leave form:', error);
                alert('Unable to open the print dialog. Please refresh the page and try again.');
            }
        }

        (function() {
            const form = document.getElementById('leaveStatusForm');
            const remarksField = form?.querySelector('textarea[name="remarks"]');
            const errorSpan = document.getElementById('leaveRemarksError');
            const approveButton = document.getElementById('leaveApproveButton');
            const rejectButton = document.getElementById('leaveRejectButton');
            const isHrReview = @js($isHR);
            const decisionModal = document.getElementById('leaveDecisionModal');
            const decisionBackdrop = document.getElementById('leaveDecisionModalBackdrop');
            const decisionTitle = document.getElementById('leaveDecisionModalTitle');
            const decisionConfirmButton = document.getElementById('leaveDecisionConfirmButton');
            const decisionCancelButton = document.getElementById('leaveDecisionCancelButton');
            let confirmedAction = null;
            let pendingButton = null;

            remarksField?.addEventListener('input', function() {
                remarksField.classList.remove('ring-2', 'ring-red-500', 'border-red-500');
                if (errorSpan) {
                    errorSpan.classList.add('hidden');
                    errorSpan.textContent = '';
                }
            });

            form?.addEventListener('submit', function(e) {
                const submitter = e.submitter || document.activeElement;
                const action = submitter ? submitter.getAttribute('value') : null;
                const remarks = remarksField?.value.trim() || '';
                if (['rejected', 'returned'].includes(action) && !remarks) {
                    e.preventDefault();
                    remarksField.classList.add('ring-2', 'ring-red-500', 'border-red-500');
                    if (errorSpan) {
                        errorSpan.textContent = action === 'returned' ? 'Remarks are required when returning this application.' : 'Remarks are required when rejecting this application.';
                        errorSpan.classList.remove('hidden');
                    }
                    remarksField.focus();
                    return;
                }

                if (action === 'approved' && confirmedAction !== action) {
                    e.preventDefault();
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
                        ? (isHrReview ? 'Verify this leave application?' : 'Approve this leave application?')
                        : 'Reject this leave application?';
                }

                if (decisionConfirmButton) {
                    decisionConfirmButton.textContent = action === 'approved'
                        ? (isHrReview ? 'Verify' : 'Approve')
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

            decisionConfirmButton?.addEventListener('click', function() {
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

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeDecisionModal();
                }
            });
        })();
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const iframe = document.getElementById('leaveFormPreview');

        if (!iframe) {
            return;
        }

        function resizeLeaveFormPreview() {
            try {
                const iframeDocument =
                    iframe.contentDocument ||
                    iframe.contentWindow.document;

                if (!iframeDocument) {
                    return;
                }

                const bodyHeight =
                    iframeDocument.body?.scrollHeight || 0;

                const documentHeight =
                    iframeDocument.documentElement?.scrollHeight || 0;

                iframe.style.height =
                    Math.max(bodyHeight, documentHeight, 1300) + 'px';
            } catch (error) {
                console.warn(
                    'Unable to resize leave form preview.',
                    error
                );
            }
        }

        iframe.addEventListener('load', function () {
            resizeLeaveFormPreview();

            setTimeout(resizeLeaveFormPreview, 300);
            setTimeout(resizeLeaveFormPreview, 800);
        });

        window.addEventListener(
            'resize',
            resizeLeaveFormPreview
        );
    });
</script>
</x-app-layout>

<x-rejection-dialog />
