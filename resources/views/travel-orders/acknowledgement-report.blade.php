<x-app-layout>
    <x-slot name="title">{{ __('Travel Authority Report (TAR)') }}</x-slot>
    @include('travel-orders.partials.acknowledgement-report-styles')
    @php
        $role = strtolower(auth()->user()->role ?? '');
        $isApprover = in_array($role, ['admin', 'hrstaff', 'recordofficer', 'chief', 'regionaldirector'], true);
        $reviewStage = $travelOrder->tar_review_status ?: ($travelOrder->tar_submitted_at ? 'pending_chief' : 'not_submitted');
        $stageLabels = [
            'pending_chief' => $role === 'employee' ? 'Pending Chief Review' : 'To Review',
            'pending_rd' => $role === 'employee' ? 'Pending Regional Director Review' : 'To Review',
            'approved' => 'Fully Approved',
            'returned' => 'Returned for Correction',
            'not_submitted' => 'Not Submitted',
        ];
        $canReview = ($reviewStage === 'pending_chief' && $role === 'chief' && strcasecmp((string) auth()->user()->employee?->division, (string) $travelOrder->employee?->division) === 0)
            || ($reviewStage === 'pending_rd' && $role === 'regionaldirector');
        $workflowSteps = [
            ['label' => 'Chief', 'status' => $travelOrder->tar_chief_status ?: 'pending', 'stage' => 'pending_chief'],
            ['label' => 'Regional Director', 'status' => $travelOrder->tar_rd_status ?: 'pending', 'stage' => 'pending_rd'],
        ];
        $returnedReviews = collect([
            [
                'stage' => __('Chief Review'),
                'role' => __('Chief'),
                'status' => $travelOrder->tar_chief_status,
                'reviewer' => $travelOrder->tarChiefReviewer ? trim(($travelOrder->tarChiefReviewer->firstname ?? '') . ' ' . ($travelOrder->tarChiefReviewer->lastname ?? '')) : null,
                'remarks' => $travelOrder->tar_chief_remarks,
            ],
            [
                'stage' => __('Regional Director Review'),
                'role' => __('Regional Director'),
                'status' => $travelOrder->tar_rd_status,
                'reviewer' => $travelOrder->tarRegionalDirectorReviewer ? trim(($travelOrder->tarRegionalDirectorReviewer->firstname ?? '') . ' ' . ($travelOrder->tarRegionalDirectorReviewer->lastname ?? '')) : null,
                'remarks' => $travelOrder->tar_rd_remarks,
            ],
        ])->map(function ($item) {
            $item['remarks'] = \App\Support\ApproverRemark::visible($item['remarks']);
            return $item;
        })->filter(function ($item) use ($travelOrder) {
            return filled($item['remarks']) && ($item['status'] === 'returned'
                || $travelOrder->tar_review_status === 'returned');
        });
    @endphp
    <div class="bg-slate-100 py-6">
        <div class="mx-auto mb-4 flex max-w-[210mm] flex-wrap items-center justify-between gap-3 px-3 sm:px-0">
            <x-page-action href="{{ $isApprover ? route('hr.travel-orders.index', ['tab' => 'reports']) : route('travel-orders.index') }}" />
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('travel-orders.ar.print', $travelOrder) }}" target="_blank" rel="noopener" data-no-transition class="inline-flex items-center gap-2 rounded-lg bg-blue-900 px-4 py-2 text-xs font-black uppercase tracking-wider text-white shadow-sm transition hover:bg-blue-800"><i class="fa-solid fa-print"></i>{{ __('Print Report') }}</a>
            </div>
        </div>
        <div class="overflow-x-auto px-3 pb-8">
            <div class="mx-auto w-[210mm] space-y-5">
                @if(session('success'))
                    <div class="rounded-xl border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
                @endif
                @if(session('error'))
                    <div class="rounded-xl border-l-4 border-red-500 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ session('error') }}</div>
                @endif

                @if($travelOrder->tar_submitted_at)
                    <section class="rounded-xl border border-slate-100 bg-white px-4 py-3.5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-2 sm:gap-x-4">
                            @foreach($workflowSteps as $step)
                                @php
                                    $isApprovedStep = $step['status'] === 'approved';
                                    $isReturnedStep = $step['status'] === 'returned';
                                    $isCurrentStep = $reviewStage === $step['stage'];
                                @endphp
                                <div class="flex items-center gap-2">
                                    <span class="h-3 w-3 shrink-0 rounded-full {{ $isApprovedStep || $isCurrentStep ? 'bg-emerald-500' : ($isReturnedStep ? 'bg-red-500' : 'bg-slate-300') }}"></span>
                                    <span class="text-xs font-bold text-slate-600 sm:text-sm">{{ $step['label'] }}</span>
                                </div>
                                @unless($loop->last)
                                    <i class="fa-solid fa-arrow-right text-xs text-slate-300"></i>
                                @endunless
                            @endforeach
                        </div>
                    </section>
                @endif

                <div class="shadow-xl">@include('travel-orders.partials.acknowledgement-report-document')</div>

                @php($tarFiles = $travelOrder->tar_attachment_list)
                @if(count($tarFiles) > 0)
                    <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="border-b border-slate-200 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-[0.16em] text-blue-900">{{ __('Supporting Documents') }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ __('Attachments submitted with this TAR') }}</p>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach($tarFiles as $fileIdx => $tarFile)
                                <div class="flex items-center justify-between gap-3 px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <i class="fa-solid fa-file-lines text-sm text-blue-800"></i>
                                        <span class="truncate text-xs font-semibold text-slate-700">{{ $tarFile['name'] }}</span>
                                    </div>
                                    <a href="{{ route('travel-orders.ar.file', ['travelOrder' => $travelOrder, 'index' => $fileIdx]) }}" target="_blank" rel="noopener" data-no-transition class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-blue-900 bg-white px-3 py-2 text-[10px] font-black uppercase tracking-wider text-blue-900 transition hover:bg-blue-50">
                                        <i class="fa-solid fa-arrow-up-right-from-square"></i>{{ __('Open File') }}
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if($returnedReviews->isNotEmpty())
                    <section class="rounded-xl border border-red-200 bg-white p-5 shadow-sm">
                        <div class="flex items-center justify-between border-b border-red-100 pb-3">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-red-100 text-red-600">
                                    <i class="fa-solid fa-circle-exclamation text-sm"></i>
                                </span>
                                <div>
                                    <h3 class="text-sm font-extrabold text-red-900">{{ __('Approver Return Remarks') }}</h3>
                                    <p class="text-[11px] font-medium text-slate-500">{{ __('This report was returned with the following notes for correction.') }}</p>
                                </div>
                            </div>
                            <span class="inline-flex rounded-full border border-red-200 bg-red-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-red-700">
                                {{ __('Returned for Correction') }}
                            </span>
                        </div>

                        <div class="mt-4 space-y-3">
                            @foreach($returnedReviews as $review)
                                <div class="rounded-lg border border-red-100 bg-red-50/50 p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-red-100/80 pb-2">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex rounded bg-red-200/60 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-red-800">{{ $review['stage'] }}</span>
                                            <span class="text-xs font-bold text-slate-800">{{ $review['reviewer'] ?: $review['role'] }}</span>
                                            @if($review['reviewer'])<span class="text-xs text-slate-400">({{ $review['role'] }})</span>@endif
                                        </div>
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-red-600">{{ __('Returned') }}</span>
                                    </div>
                                    <div class="mt-2.5 whitespace-pre-wrap text-xs font-semibold leading-relaxed text-slate-800">{{ $review['remarks'] ?: __('No specific remarks provided.') }}</div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if($travelOrder->tar_submitted_at && $canReview)
                    <section class="border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-700">{{ __('Current Review Action') }}</p>
                                <h2 class="mt-1 text-xl font-black text-slate-900">{{ __('Verify TAR') }}</h2>
                            </div>
                            <span class="inline-flex rounded-full border px-3 py-2 text-[10px] font-black uppercase tracking-wider {{ $reviewStage === 'approved' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : ($reviewStage === 'returned' ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber-200 bg-amber-50 text-amber-700') }}">
                                {{ $stageLabels[$reviewStage] ?? ucfirst(str_replace('_', ' ', $reviewStage)) }}
                            </span>
                        </div>

                            <form id="tarReviewForm" method="POST" action="{{ route('travel-orders.tar.review', $travelOrder) }}" class="mt-4">
                                @csrf
                                @method('PATCH')
                                <label for="tar_review_remarks" class="text-xs font-black uppercase tracking-widest text-slate-600">{{ __('Remarks / Notes') }}</label>
                                <textarea id="tar_review_remarks" name="remarks" rows="3" class="mt-2 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600" placeholder="{{ __('Optional when approving; required when returning.') }}">{{ old('remarks') }}</textarea>
                                @error('remarks')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                                <p id="tarRemarksError" class="mt-1 hidden text-xs font-semibold text-red-600"></p>
                                <p class="mt-2 text-xs text-slate-400">{{ __('Remarks are required when returning the report to the employee.') }}</p>
                                <div class="mt-4 flex flex-wrap justify-end gap-3">
                                    <button id="tarReturnButton" type="submit" name="action" value="return" class="inline-flex min-h-11 min-w-48 items-center justify-center gap-2 rounded-xl border border-red-300 bg-white px-5 text-xs font-black uppercase tracking-wider text-red-600 transition hover:bg-red-50">
                                        <i class="fa-solid fa-xmark"></i>{{ __('Return TAR') }}
                                    </button>
                                    <button id="tarApproveButton" type="submit" name="action" value="approve" class="inline-flex min-h-11 min-w-48 items-center justify-center gap-2 rounded-xl bg-blue-800 px-5 text-xs font-black uppercase tracking-wider text-white transition hover:bg-blue-900">
                                        <i class="fa-solid fa-check"></i>{{ __('Approve TAR') }}
                                    </button>
                                </div>
                            </form>

                            <div
                                id="tarApproveConfirmModal"
                                class="fixed inset-0 z-[100000] hidden items-center justify-center p-4"
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="tarApproveConfirmTitle"
                            >
                                <div id="tarApproveConfirmBackdrop" class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
                                <div class="relative z-10 w-full max-w-xs overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                                    <div class="px-5 py-6 text-center">
                                        <h2 id="tarApproveConfirmTitle" class="text-base font-black text-slate-900">{{ __('Approve this TAR?') }}</h2>
                                    </div>
                                    <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3 sm:flex-row sm:justify-between">
                                        <button type="button" id="tarApproveCancelButton" class="inline-flex items-center justify-center rounded-lg border border-orange-300 bg-white px-3 py-2 text-[11px] font-black uppercase tracking-widest text-orange-600 transition hover:bg-orange-50">
                                            {{ __('Cancel') }}
                                        </button>
                                        <button type="button" id="tarApproveConfirmButton" class="inline-flex items-center justify-center rounded-lg bg-blue-900 px-3 py-2 text-[11px] font-black uppercase tracking-widest text-white transition hover:bg-blue-800">
                                            {{ __('Approve') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <script>
                                document.addEventListener('DOMContentLoaded', function () {
                                    const form = document.getElementById('tarReviewForm');
                                    const remarksField = document.getElementById('tar_review_remarks');
                                    const errorSpan = document.getElementById('tarRemarksError');
                                    const approveButton = document.getElementById('tarApproveButton');
                                    const approveModal = document.getElementById('tarApproveConfirmModal');
                                    const approveConfirmButton = document.getElementById('tarApproveConfirmButton');
                                    const approveCancelButton = document.getElementById('tarApproveCancelButton');
                                    const approveBackdrop = document.getElementById('tarApproveConfirmBackdrop');
                                    let confirmedApprove = false;

                                    if (!form) return;

                                    remarksField?.addEventListener('input', function () {
                                        if (remarksField.value.trim() !== '') {
                                            remarksField.classList.remove('border-red-400', 'focus:border-red-500', 'focus:ring-red-500');
                                            errorSpan?.classList.add('hidden');
                                        }
                                    });

                                    form.addEventListener('submit', function (event) {
                                        const submitter = event.submitter;
                                        const action = submitter?.value || '';

                                        if (action === 'return' && (!remarksField || remarksField.value.trim() === '')) {
                                            event.preventDefault();
                                            remarksField?.classList.add('border-red-400', 'focus:border-red-500', 'focus:ring-red-500');
                                            if (errorSpan) {
                                                errorSpan.textContent = 'Remarks are required when returning this TAR.';
                                                errorSpan.classList.remove('hidden');
                                            }
                                            remarksField?.focus();
                                            return;
                                        }

                                        if (action === 'approve' && !confirmedApprove) {
                                            event.preventDefault();
                                            approveModal?.classList.remove('hidden');
                                            approveModal?.classList.add('flex');
                                            document.documentElement.classList.add('overflow-hidden');
                                            document.body.classList.add('overflow-hidden');
                                        }
                                    });

                                    function closeModal() {
                                        approveModal?.classList.add('hidden');
                                        approveModal?.classList.remove('flex');
                                        document.documentElement.classList.remove('overflow-hidden');
                                        document.body.classList.remove('overflow-hidden');
                                    }

                                    approveCancelButton?.addEventListener('click', closeModal);
                                    approveBackdrop?.addEventListener('click', closeModal);
                                    approveConfirmButton?.addEventListener('click', function () {
                                        confirmedApprove = true;
                                        closeModal();
                                        form.requestSubmit(approveButton);
                                    });
                                });
                            </script>
                    </section>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
