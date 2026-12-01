<?php
namespace App\Support;

class DtrSlotCells
{
    public static function build($record, array $labels): array
    {
        $cells=[];
        foreach(['time_in','am_out','pm_in','time_out'] as $slot){
            $time=data_get($record,$slot);
            $label=filled($time)?'':trim((string)($labels[$slot]??''));
            $last=count($cells)-1;
            if($label!=='' && $last>=0 && blank($cells[$last]['time']) && $cells[$last]['label']===$label){
                $cells[$last]['span']++;
                $cells[$last]['slots'][]=$slot;
            }else $cells[]=['time'=>$time,'label'=>$label,'span'=>1,'slots'=>[$slot]];
        }
        return $cells;
    }
}
