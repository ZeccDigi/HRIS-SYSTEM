<?php
use App\Models\DtrRecord;
use Illuminate\Support\Facades\Blade;

function dtrSlotDom($record,array $labels): DOMXPath {
    $html=Blade::render('<table><tbody><tr><x-dtr-time-slots :record="$record" :labels="$labels" /></tr></tbody></table>',compact('record','labels'));
    $dom=new DOMDocument;@$dom->loadHTML($html);return new DOMXPath($dom);
}
test('one AM punch retains its time and a shared reference spans the three remaining slots',function(){
    $xpath=dtrSlotDom(new DtrRecord(['time_in'=>'07:31:00']),array_fill_keys(['time_in','am_out','pm_in','time_out'],'TA-2026-11-18-001'));
    expect($xpath->query('//td')->length)->toBe(2)
        ->and(trim($xpath->query('//td')->item(0)->textContent))->toBe('07:31 AM')
        ->and($xpath->query('//td[@colspan="3"]')->length)->toBe(1)
        ->and(trim($xpath->query('//td[@colspan="3"]')->item(0)->textContent))->toBe('TA-2026-11-18-001');
});
test('merging never crosses recorded punches or different coverage',function(){
    $xpath=dtrSlotDom(new DtrRecord(['pm_in'=>'13:05:00']),array_fill_keys(['time_in','am_out','pm_in','time_out'],'LR-2026-0001'));
    expect($xpath->query('//td')->length)->toBe(3)->and($xpath->query('//td[@colspan="2"]')->length)->toBe(1)
        ->and(trim($xpath->query('//td')->item(1)->textContent))->toBe('01:05 PM');
    $xpath=dtrSlotDom(null,['time_in'=>'LS-2026-0001','am_out'=>'LS-2026-0001','pm_in'=>'CTO-2026-0001']);
    expect($xpath->query('//td')->length)->toBe(3)->and(trim($xpath->query('//td')->item(2)->textContent))->toBe('');
});
test('unrecorded unlabeled slots stay blank',function(){
    $xpath=dtrSlotDom(null,[]);
    expect($xpath->query('//td')->length)->toBe(4);
    foreach($xpath->query('//td') as $cell)expect(trim($cell->textContent))->toBe('');
});
