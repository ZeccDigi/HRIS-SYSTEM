@php
    $compactSchedule = $compact ?? false;
    $scheduleCellClass = $compactSchedule ? 'px-3 py-2' : 'p-3';
    $weekdays = ['monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday', 'thursday' => 'Thursday', 'friday' => 'Friday'];
    $formatCoreSlot = function ($value) {
        if (!filled($value)) return '—';
        try { return \Carbon\Carbon::parse($value)->format('h:i A'); }
        catch (\Throwable $exception) { return $value; }
    };
@endphp
@if(empty($schedule))
    <p class="{{ $compactSchedule ? 'text-xs' : 'text-sm' }} text-slate-500">No approved core time assigned.</p>
@else
    <p class="{{ $compactSchedule ? 'mb-2 text-xs' : 'mb-3 text-sm' }} text-slate-600">{{ $start?->format('M d, Y') ?? 'No start date' }} to {{ $end?->format('M d, Y') ?? 'No end date' }}</p>
    <div class="overflow-x-auto rounded-lg border border-slate-200">
        <table class="w-full {{ $compactSchedule ? 'min-w-[520px] text-xs' : 'min-w-[600px] text-sm' }} text-left">
            <thead class="bg-slate-50 {{ $compactSchedule ? 'text-[10px] font-bold uppercase tracking-wider' : 'text-xs' }} text-slate-500"><tr><th class="{{ $scheduleCellClass }}">Day</th><th class="{{ $scheduleCellClass }}">AM In</th><th class="{{ $scheduleCellClass }}">AM Out</th><th class="{{ $scheduleCellClass }}">PM In</th><th class="{{ $scheduleCellClass }}">PM Out</th></tr></thead>
            <tbody>@foreach($weekdays as $key => $label)<tr class="border-t border-slate-100"><th class="{{ $scheduleCellClass }} font-medium">{{ $label }}</th>@foreach(['am_start','am_end','pm_start','pm_end'] as $slot)<td class="whitespace-nowrap {{ $scheduleCellClass }}">{{ $formatCoreSlot(data_get($schedule, $key.'.'.$slot)) }}</td>@endforeach</tr>@endforeach</tbody>
        </table>
    </div>
@endif
