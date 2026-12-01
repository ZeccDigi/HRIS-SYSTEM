@forelse($orders as $order)
    @php
        $employeeName = trim(($order->employee?->firstname ?? '') . ' ' . ($order->employee?->lastname ?? '')) ?: 'N/A';
        $reviewStage = $order->tar_review_status ?: 'pending_chief';
        $stageLabels = [
            'pending_chief' => 'To Review',
            'pending_rd' => 'To Review',
            'approved' => 'Approved',
            'returned' => 'Returned',
        ];
        $approvalDotClass = fn (string $status) => match (strtolower($status)) {
            'approved' => 'bg-green-500',
            'returned', 'rejected' => 'bg-red-500',
            default => 'bg-gray-300',
        };
        $chiefStatus = strtolower((string) ($order->tar_chief_status ?: 'pending'));
        $regionalDirectorStatus = strtolower((string) ($order->tar_rd_status ?: 'pending'));
        $searchText = strtolower(implode(' ', array_filter([
            $order->ta_number,
            $employeeName,
            $order->employee?->division,
            $order->places_of_travel,
            $stageLabels[$reviewStage] ?? $reviewStage,
        ])));
    @endphp
    <tr
        class="transition hover:bg-blue-50/40"
        data-manage-travel-row="reports"
        data-search="{{ $searchText }}"
        data-type="{{ $order->travel_type }}"
        data-status="{{ strtolower((string) $order->status) }}"
        data-filed="{{ $order->tar_submitted_at?->timestamp ?? $order->created_at?->timestamp ?? 0 }}"
    >
        <td class="px-2 py-2.5 align-middle text-xs leading-5 text-slate-600">{{ $order->tar_submitted_at?->format('M d, Y') ?? 'N/A' }}</td>
        <td class="break-words px-2 py-2.5 align-middle text-xs font-bold leading-5 text-slate-900">{{ $order->ta_number }}</td>
        <td class="break-words px-2 py-2.5 align-middle text-xs font-semibold leading-5 text-slate-900" title="{{ $employeeName }}">{{ $employeeName }}</td>
        <td class="px-2 py-2.5 text-center align-middle">
            <div class="flex justify-center">
                <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $approvalDotClass($chiefStatus) }}" title="{{ __('Chief') }}: {{ ($chiefStatus === 'pending' ? 'To Review' : ucfirst($chiefStatus)) }}"></span>
            </div>
        </td>
        <td class="px-2 py-2.5 text-center align-middle">
            <div class="flex justify-center">
                <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $approvalDotClass($regionalDirectorStatus) }}" title="{{ __('Regional Director') }}: {{ ($regionalDirectorStatus === 'pending' ? 'To Review' : ucfirst($regionalDirectorStatus)) }}"></span>
            </div>
        </td>
        <td class="px-2 py-2.5 align-middle text-xs leading-5 text-slate-600">{{ $order->visible_tar_deadline?->format('M d, Y') ?? '—' }}</td>
        <td class="px-2 py-2.5 align-middle">
            <span class="inline-flex whitespace-nowrap rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider {{ $reviewStage === 'approved' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : ($reviewStage === 'returned' ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber-200 bg-amber-50 text-amber-700') }}">
                {{ $stageLabels[$reviewStage] ?? ucfirst(str_replace('_', ' ', $reviewStage)) }}
            </span>
        </td>
        <td class="px-2 py-2.5 text-center align-middle">
            <div class="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                <a href="{{ route('travel-orders.ar.show', $order) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-indigo-700 transition hover:bg-indigo-50" title="{{ __('Open and review report') }}" aria-label="{{ __('Open and review report') }}">
                    <i class="fa-solid fa-eye"></i>
                </a>
                <x-personal-archive-action category="travel-orders" :record="$order" />
            </div>
        </td>
    </tr>
@empty
    <tr><td colspan="8" class="px-6 py-10 text-center text-sm text-gray-500">{{ __('No TAR records have been submitted.') }}</td></tr>
@endforelse
