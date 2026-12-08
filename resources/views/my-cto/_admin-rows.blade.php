@forelse($requests as $request)
    @php
        $statusColors = [
            'pending' => 'border-orange-100 bg-orange-50 text-orange-700',
            'approved' => 'border-green-100 bg-green-50 text-green-600',
            'rejected' => 'border-red-100 bg-red-50 text-red-600',
            'expired' => 'border-slate-200 bg-slate-100 text-slate-600',
        ];

        $requestStatus = strtolower(
            (string) ($request->status ?: 'pending')
        );

        $statusColor = $statusColors[$requestStatus]
            ?? 'border-gray-100 bg-gray-50 text-gray-600';

        $requestType = strtolower(
            (string) ($request->type ?? '')
        );

        $employeeName = trim(
            ($request->employee?->firstname ?? '') . ' ' .
            ($request->employee?->lastname ?? '')
        );

        $searchText = Str::lower(
            implode(' ', array_filter([
                $employeeName,
                $request->employee?->division,
                $request->type_label,
                $request->purpose,
                $requestStatus,
            ]))
        );

        $hrStatus = strtolower(
            (string) ($request->hrstaff_status ?: 'pending')
        );

        $chiefStatus = strtolower(
            (string) ($request->chief_status ?: 'pending')
        );

        $rdStatus = strtolower(
            (string) ($request->rd_status ?: 'pending')
        );

        $approvalDotClass = fn (string $status) => match ($status) {
            'approved' => 'bg-green-500',
            'rejected' => 'bg-red-500',
            default => 'bg-gray-300',
        };

        /*
         * review = To Review CTO table
         * view   = All CTO table
         */
        $rowSection = ($actionMode ?? 'view') === 'review'
            ? 'pending'
            : 'all';

        $role = strtolower(
            (string) (auth()->user()->role ?? '')
        );

        $isHR = in_array(
            $role,
            ['hrstaff', 'hr staff', 'admin'],
            true
        );

        $previewPayload = [
            'title' => (string) $request->type_label,
            'date' => $request->created_at?->format('M d, Y') ?? 'N/A',
            'status' => $requestStatus,
            'remarks' => trim(
                collect([
                    $request->rd_remarks,
                    $request->chief_remarks,
                    $request->hrstaff_remarks,
                ])
                    ->filter()
                    ->implode(' ')
            ) ?: 'No remarks available.',
            'printUrl' => route('my-cto.print', [
                'ctoRequest' => $request->id,
                'preview' => 1,
            ]),
            'directPrintUrl' => route(
                'my-cto.print',
                $request->id
            ),
        ];
    @endphp

    <tr
        class="transition-colors hover:bg-gray-50/70"
        data-approval-row="{{ $request->id }}"
        data-manage-cto-row="{{ $rowSection }}"
        data-search="{{ $searchText }}"
        data-type="{{ $requestType }}"
        data-status="{{ $requestStatus }}"
        data-employee="{{ Str::lower($employeeName) }}"
        data-filed="{{ $request->created_at?->timestamp ?? 0 }}"
    >
        {{-- Date Filed --}}
        <td class="px-2 py-3 align-middle">
            <div class="min-w-0 whitespace-normal break-words font-medium text-gray-700" style="font-size:13px;line-height:1.35">
                {{ $request->created_at?->format('M d, Y') ?? __('N/A') }}
            </div>
        </td>

        {{-- Employee: name only --}}
        <td class="px-2 py-3 align-middle">
            <div
                class="min-w-0 whitespace-normal break-words [overflow-wrap:anywhere] font-bold text-gray-900"
                style="font-size:13px;line-height:1.35"
                title="{{ $employeeName }}"
            >
                {{ $employeeName ?: __('N/A') }}
            </div>
            @if($request->credit_source === 'hr_direct')
                <span class="text-[10px] font-semibold text-indigo-700">{{ __('Filed by HR') }}</span>
            @endif
        </td>

        {{-- Type --}}
        <td class="px-2 py-3 align-middle">
            <span
                class="whitespace-normal break-words font-medium text-gray-900"
                style="font-size:13px;line-height:1.35"
            >
                {{ $request->type_label }}
            </span>
        </td>

        {{-- Human Resource status: circle only --}}
        <td class="px-2 py-3 text-center align-middle">
            <div class="flex items-center justify-center">
                <span
                    class="h-2.5 w-2.5 shrink-0 rounded-full {{ $approvalDotClass($hrStatus) }}"
                    title="{{ ($hrStatus === 'pending' ? 'To Review' : ucfirst($hrStatus)) }}"
                    aria-label="{{ __('Human Resource status: :status', [
                        'status' => ($hrStatus === 'pending' ? 'To Review' : ucfirst($hrStatus)),
                    ]) }}"
                ></span>
            </div>
        </td>

        {{-- Chief status: circle only --}}
        <td class="px-2 py-3 text-center align-middle">
            <div class="flex items-center justify-center">
                <span
                    class="h-2.5 w-2.5 shrink-0 rounded-full {{ $approvalDotClass($chiefStatus) }}"
                    title="{{ ($chiefStatus === 'pending' ? 'To Review' : ucfirst($chiefStatus)) }}"
                    aria-label="{{ __('Chief status: :status', [
                        'status' => ($chiefStatus === 'pending' ? 'To Review' : ucfirst($chiefStatus)),
                    ]) }}"
                ></span>
            </div>
        </td>

        {{-- Regional Director status: circle only --}}
        <td class="px-2 py-3 text-center align-middle">
            <div class="flex items-center justify-center">
                <span
                    class="h-2.5 w-2.5 shrink-0 rounded-full {{ $approvalDotClass($rdStatus) }}"
                    title="{{ ($rdStatus === 'pending' ? 'To Review' : ucfirst($rdStatus)) }}"
                    aria-label="{{ __('Regional Director status: :status', [
                        'status' => ($rdStatus === 'pending' ? 'To Review' : ucfirst($rdStatus)),
                    ]) }}"
                ></span>
            </div>
        </td>

        {{-- Status --}}
        <td class="px-2 py-3 text-center align-middle">
            <span
                class="inline-flex whitespace-nowrap rounded-full border px-2 py-1 text-center text-[10px] font-bold uppercase leading-4 {{ $statusColor }}"
            >
                {{ ($requestStatus === 'pending' ? 'To Review' : ucfirst($requestStatus)) }}
            </span>
        </td>

        {{-- Actions --}}
        <td class="px-1 py-3 text-center align-middle">
            <div class="mx-auto flex w-fit items-center justify-center gap-1">

                {{-- View --}}
                <a
                    href="{{ route('my-cto.show', $request) }}"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition-colors hover:bg-indigo-50 hover:text-indigo-900"
                    title="{{ __('View details') }}"
                    aria-label="{{ __('View details') }}"
                >
                    <i class="fa-solid fa-eye text-sm"></i>
                </a>

                {{-- Print --}}
                <a
                    href="{{ route('my-cto.print', $request) }}"
                    target="_blank"
                    rel="noopener"
                    data-no-transition
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900"
                    title="{{ __('Print CTO') }}"
                    aria-label="{{ __('Print CTO') }}"
                >
                    <i class="fa-solid fa-print text-sm"></i>
                </a>

                <x-personal-archive-action category="cto" :record="$request" />
                @if(in_array(strtolower(auth()->user()->role ?? ''), ['admin', 'hrstaff', 'hr staff'], true))
                    <form action="{{ route('hr.cto.destroy', $request) }}" method="POST" class="inline-block" data-archive-question="{{ __('Archive this CTO request?') }}">
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-red-600 transition hover:bg-red-50 hover:text-red-900"
                            title="{{ __('Archive') }}"
                            aria-label="{{ __('Archive CTO request') }}"
                        >
                            <i class="fa-solid fa-box-archive text-sm"></i>
                        </button>
                    </form>
                @endif

            </div>
        </td>
    </tr>

@empty
    <tr>
        <td
            colspan="8"
            class="px-4 py-10 text-center text-sm font-medium italic text-gray-500"
        >
            {{ $emptyMessage }}
        </td>
    </tr>
@endforelse

@if(($actionMode ?? 'view') === 'review')
    @once
        <script>
            window.getCtoManagerData = function () {
                const root = document.querySelector(
                    '[x-data^="manageCtoRequests"]'
                );

                if (!root) {
                    return null;
                }

                if (window.Alpine && typeof window.Alpine.$data === 'function') {
                    return window.Alpine.$data(root);
                }

                return root.__x?.$data || root._x_dataStack?.[0] || null;
            };

            window.openCtoApproveModal = function (id, title, isHR) {
                const manager = window.getCtoManagerData();

                if (!manager) {
                    return;
                }

                manager.openApproveModal(id, title, isHR);
            };

            window.openCtoRejectModal = function (id, title, isHR) {
                const manager = window.getCtoManagerData();

                if (!manager) {
                    return;
                }

                manager.openRejectModal(id, title, isHR);
            };
        </script>
    @endonce
@endif
