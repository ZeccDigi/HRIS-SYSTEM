@props(['record'=>null,'labels'=>[],'mode'=>'screen'])
@foreach(\App\Support\DtrSlotCells::build($record,$labels) as $cell)
    <td colspan="{{ $cell['span'] }}" data-dtr-slots="{{ implode(' ', $cell['slots']) }}"
        class="{{ $mode==='screen' ? 'border border-slate-300 px-2 py-1' : ($mode==='monitor' ? 'px-3 py-2.5 align-top text-center font-bold text-[11px] text-slate-900' : '') }} {{ $cell['label']!=='' ? 'dtr-reference-cell reference-cell text-blue-700' : '' }}"
        @if($cell['label']!=='') style="font-size:inherit;line-height:inherit;overflow-wrap:anywhere;text-align:center;" @endif>
        @if(filled($cell['time'])){{ \Carbon\Carbon::parse($cell['time'])->format('h:i A') }}@elseif($cell['label']!=='')<span class="dtr-reference-value" title="{{ $cell['label'] }}">{{ $cell['label'] }}</span>@endif
    </td>
@endforeach
