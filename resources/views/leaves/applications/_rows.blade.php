@forelse($leaves as $leaf)
    @php
        $hrStatus = strtolower($leaf->hrstaff_status ?: 'pending');
        $chiefStatus = strtolower($leaf->chief_status ?: 'pending');
        $rdStatus = strtolower($leaf->rd_status ?: 'pending');

        $stages = [
            [
                'label' => 'HR',
                'status' => $hrStatus,
            ],
            [
                'label' => 'Chief',
                'status' => $chiefStatus,
            ],
            [
                'label' => 'Regional Director',
                'status' => $rdStatus,
            ],
        ];

        $approvedCount = collect($stages)
            ->where('status', 'approved')
            ->count();

        $hasRejected = collect($stages)
            ->contains(
                fn ($stage) => $stage['status'] === 'rejected'
            );

        /* Temporarily disabled: keep pending leaves displaying as "To Review" until expired status is re-enabled.
        $displayStatus = match (strtolower((string) $leaf->status)) {
            'expired' => 'expired',
            'cancelled' => 'cancelled',
            default => $hasRejected ? 'rejected' : ($approvedCount === 3 ? 'approved' : 'pending'),
        };
        */
        $displayStatus = $hasRejected
            ? 'rejected'
            : ($approvedCount === 3 ? 'approved' : 'pending');

        $statusClass = match ($displayStatus) {
            'approved' => 'bg-green-500 text-white',
            'rejected' => 'bg-red-500 text-white',
            default => 'border border-orange-100 bg-orange-50 text-orange-700',
        };

        $approvalDotClass = fn (string $status) => match ($status) {
            'approved' => 'bg-green-500',
            'rejected' => 'bg-red-500',
            default => 'bg-gray-300',
        };

        $leaveTypeName = Str::of($leaf->leaveType?->name ?? '')
            ->replaceMatches('/\s+Leave\b/i', '')
            ->replaceMatches('/\s*\/\s*/', '/ ')
            ->trim();

        $employeeName = trim(
            ($leaf->employee?->firstname ?? '') . ' ' .
            ($leaf->employee?->lastname ?? '')
        );

        $hrStaffName = $leaf->hrstaff
            ? trim(
                ($leaf->hrstaff->firstname ?? '') . ' ' .
                ($leaf->hrstaff->lastname ?? '')
            )
            : __('HR Admin');

        $chiefName = $leaf->chief
            ? trim(
                ($leaf->chief->firstname ?? '') . ' ' .
                ($leaf->chief->lastname ?? '')
            )
            : __('Division Chief');

        $regionalDirectorName = $leaf->regionalDirector
            ? trim(
                ($leaf->regionalDirector->firstname ?? '') . ' ' .
                ($leaf->regionalDirector->lastname ?? '')
            )
            : __('Regional Director');

        $previewPayload = [
            'title' => (string) $leaveTypeName,
            'date' => \Carbon\Carbon::parse($leaf->date_filed)->format('M d, Y'),
            'status' => (string) $displayStatus,
            'remarks' => trim(
                collect([
                    $leaf->rd_remarks,
                    $leaf->hrstaff_remarks,
                    $leaf->chief_remarks,
                    $leaf->remarks,
                ])->filter()->implode(' ')
            ) ?: 'No remarks available.',
            'printUrl' => route(
                'leave-applications.print',
                [
                    'leaveApplication' => $leaf->id,
                    'preview' => 1,
                ]
            ),
            'directPrintUrl' => route(
                'leave-applications.print',
                [
                    'leaveApplication' => $leaf->id,
                    'auto_print' => 1,
                ]
            ),
        ];

        $role = strtolower(auth()->user()->role ?? '');

        $isHR = in_array(
            $role,
            ['hrstaff', 'hr staff', 'admin'],
            true
        );

        $isReviewMode = ($actionMode ?? 'view') === 'review';
    @endphp

    <tr class="transition-colors hover:bg-gray-50/70">

        {{-- Date Filed --}}
        <td class="px-2 py-3 text-center align-middle">
            <div class="min-w-0 break-words text-center font-medium text-gray-700" style="font-size:13px;line-height:1.35">
                {{ \Carbon\Carbon::parse($leaf->date_filed)->format('M d, Y') }}
            </div>
        </td>

        {{-- Employee Name --}}
        <td class="px-2 py-3 align-middle">
            <div
                class="min-w-0 break-words font-bold text-gray-900 [overflow-wrap:anywhere]"
                style="font-size:13px;line-height:1.35"
                title="{{ $employeeName }}"
            >
                {{ $employeeName ?: __('N/A') }}
            </div>
        </td>

        {{-- Leave Type --}}
        <td class="px-2 py-3 text-left align-middle">
            <div
                class="min-w-0 break-normal whitespace-normal text-left font-normal text-gray-900"
                style="font-size:13px;line-height:1.35"
                title="{{ $leaveTypeName }}"
            >
                {{ $leaveTypeName ?: __('N/A') }}
                @if($leaf->is_monetization)<span class="mt-1 block text-xs text-blue-800">{{ number_format((float) $leaf->monetization_days, 3) }} days · ₱{{ number_format((float) $leaf->monetization_amount, 2) }}</span>@endif
            </div>
        </td>

        

        {{-- HR: Leave Credit Certification --}}
        <td class="px-1 py-3 text-center align-middle">
            <div class="flex min-w-0 items-center justify-center">
                <span
                    class="h-3 w-3 shrink-0 rounded-full {{ $approvalDotClass($hrStatus) }}"
                    title="{{ __('Leave Certification') }}: {{ ($hrStatus === 'pending' ? 'To Review' : ucfirst($hrStatus)) }}"
                ></span>
            </div>
        </td>

        {{-- Chief: Recommending Approval --}}
        <td class="px-1 py-3 text-center align-middle">
            <div class="flex min-w-0 items-center justify-center">
                <span
                    class="h-3 w-3 shrink-0 rounded-full {{ $approvalDotClass($chiefStatus) }}"
                    title="{{ __('Recommending Approval') }}: {{ ($chiefStatus === 'pending' ? 'To Review' : ucfirst($chiefStatus)) }}"
                ></span>
            </div>
        </td>

        {{-- Regional Director: Final Approval --}}
        <td class="px-1 py-3 text-center align-middle">
            <div class="flex min-w-0 items-center justify-center">
                <span
                    class="h-3 w-3 shrink-0 rounded-full {{ $approvalDotClass($rdStatus) }}"
                    title="{{ __('Approval') }}: {{ ($rdStatus === 'pending' ? 'To Review' : ucfirst($rdStatus)) }}"
                ></span>
            </div>
        </td>
{{-- Status --}}
       <td class="px-2 py-3 text-center align-middle">
            <span
                class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-[10px] font-bold uppercase {{ $statusClass }}"
            >
                {{ ($displayStatus === 'pending' ? 'To Review' : ucfirst($displayStatus)) }}
            </span>
        </td>
        {{-- Actions --}}
       <td class="px-2 py-3 text-center align-middle">
    <div class="mx-auto flex w-fit items-center justify-center gap-1">
        {{-- View --}}
        <a
            href="{{ route('leave-applications.show', $leaf) }}"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition-colors hover:bg-indigo-50 hover:text-indigo-900"
            title="{{ __('View details') }}"
            aria-label="{{ __('View details') }}"
        >
            <i class="fa-solid fa-eye text-sm"></i>
        </a>

        {{-- Print --}}
        <a
            href="{{ route('leave-applications.print', ['leaveApplication' => $leaf->id, 'auto_print' => 1]) }}"
            target="_blank"
            rel="noopener"
            data-no-transition
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900"
            title="{{ __('Print leave form') }}"
            aria-label="{{ __('Print leave form') }}"
        >
            <i class="fa-solid fa-print text-sm"></i>
        </a>

        <x-personal-archive-action category="leave" :record="$leaf" />
                @if(in_array(strtolower(auth()->user()->role ?? ''), ['admin', 'hrstaff', 'hr staff'], true))
            {{-- Archive --}}
            <form action="{{ route('leave-applications.destroy', $leaf) }}" method="POST" class="inline-block" data-archive-question="{{ __('Archive this leave application?') }}">
                @csrf
                @method('DELETE')
                <button
                    type="submit"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-red-600 transition-colors hover:bg-red-50 hover:text-red-900"
                    title="{{ __('Archive') }}"
                    aria-label="{{ __('Archive leave application') }}"
                >
                    <i class="fa-solid fa-box-archive text-sm"></i>
                </button>
            </form>
        @endif
    </div>
</td>

@empty
    <tr>
        <td colspan="8" class="px-4 py-12 text-center">
            <div class="mb-2 text-gray-400">
                <svg
                    class="mx-auto h-12 w-12 text-gray-300"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                    />
                </svg>
            </div>

            <p class="font-medium italic text-gray-500">
                {{ $emptyMessage ?? __('No leave applications found.') }}
            </p>
        </td>
    </tr>
@endforelse

@if(($actionMode ?? 'view') === 'review')
    @once
        <script>
            window.getLeaveApplicationPageData = function () {
                const root = document.querySelector(
                    '[x-data="leaveApplicationPreviewPage()"]'
                );

                if (!root) {
                    return null;
                }

                if (window.Alpine && typeof window.Alpine.$data === 'function') {
                    return window.Alpine.$data(root);
                }

                return root.__x?.$data || root._x_dataStack?.[0] || null;
            };

            window.openLeaveApproveModal = function (id, title, isHR) {
                const page = window.getLeaveApplicationPageData();

                if (!page) {
                    return;
                }

                page.openApproveModal(id, title, isHR);
            };

            window.openLeaveRejectModal = function (id, title, isHR) {
                const page = window.getLeaveApplicationPageData();

                if (!page) {
                    return;
                }

                page.openRejectModal(id, title, isHR);
            };

            window.submitLeaveRejectRow = function (id, isHR) {
                window.openLeaveRejectModal(
                    id,
                    'Leave-' + id,
                    isHR
                );
            };
        </script>
    @endonce
@endif
