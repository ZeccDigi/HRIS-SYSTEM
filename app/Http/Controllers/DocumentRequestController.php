<?php
namespace App\Http\Controllers;

use App\Models\PdsSnapshot;
use App\Models\Saln;
use App\Services\PdsCompletionService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DocumentRequestController extends Controller
{
    public function index(Request $request)
    {
        return $this->manage($request, 'pds');
    }

    public function salnIndex(Request $request)
    {
        return $this->manage($request, 'saln');
    }

    private function manage(Request $request, string $documentType)
    {
        $request->validate(['tab'=>'nullable|in:pending,all,pending-pds,all-pds,pending-saln,all-saln','year'=>'nullable|integer|min:1900|max:2100','search'=>'nullable|string|max:150','page'=>'nullable|integer|min:1|max:100000','per_page'=>'nullable|integer|in:5,10,20,50']);
        $perPage = (int) $request->query('per_page', 5);
        $perPage = in_array($perPage, [5, 10, 20, 50], true) ? $perPage : 5;
        $requestedTab=(string)$request->query('tab', 'pending');
        $tab=str_starts_with($requestedTab, 'all') ? 'all' : 'pending';
        $year=$request->filled('year')?$request->integer('year'):now('Asia/Manila')->year;
        $search=trim((string)$request->query('search',''));
        $terms=preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);
        $employeeFilter=function($query)use($terms){
            foreach($terms as $term)$query->where(fn($names)=>$names->where('firstname','like','%'.$term.'%')->orWhere('lastname','like','%'.$term.'%')->orWhere('middlename','like','%'.$term.'%')->orWhere('division','like','%'.$term.'%'));
        };
        $years=($documentType === 'pds'
            ? PdsSnapshot::whereNotNull('submitted_at')->whereHas('employee')->pluck('year')
            : Saln::whereNotNull('submitted_at')->whereHas('employee')->pluck('as_of_date')->map(fn($date)=>$date->year))
            ->push(now('Asia/Manila')->year)->push($year)->unique()->sortDesc()->values();
        if($documentType === 'pds'){
            $records=PdsSnapshot::with(['employee.pdsSectionReviews'])->whereNotNull('submitted_at')->where('year',$year)->whereHas('employee')
                ->when($search!=='',fn($query)=>$query->whereHas('employee',$employeeFilter))->get()->map(function($snapshot){
                    $employee=$snapshot->employee;
                    $live=$snapshot->year===(int)now()->year && $snapshot->year===(int)($employee->pds_record_year??now()->year);
                    $reviews=$live?$employee->pdsSectionReviews:collect($snapshot->reviews??[]);
                    $hasPending = $reviews->contains(fn ($r) => data_get($r, 'status') === 'pending');
                    $hasRejected = $reviews->contains(fn ($r) => data_get($r, 'status') === 'rejected');
                    $status = $hasPending ? 'pending' : ($hasRejected ? 'rejected' : ($reviews->isNotEmpty() ? 'approved' : 'pending'));
                    return ['employee'=>$employee,'year'=>$snapshot->year,'submitted_at'=>$snapshot->submitted_at,'status'=>$status,'record'=>$snapshot];
                });
        }else{
            $records=Saln::with('employee')->whereNotNull('submitted_at')->whereYear('as_of_date',$year)->whereHas('employee')
                ->when($search!=='',fn($query)=>$query->whereHas('employee',$employeeFilter))->get()->map(fn($saln)=>['employee'=>$saln->employee,'year'=>$saln->as_of_date->year,'submitted_at'=>$saln->submitted_at,'status'=>$saln->review_status??'pending','record'=>$saln]);
        }
        if($tab === 'pending')$records=$records->where('status','pending');
        $records=$records->sortByDesc('submitted_at')->values();
        $page=max(1,$request->integer('page',1));
        $indexRoute=$documentType === 'pds' ? 'hr.documents.index' : 'hr.saln.index';
        $requests=new LengthAwarePaginator($records->forPage($page,$perPage)->values(),$records->count(),$perPage,$page,['path'=>route($indexRoute),'query'=>$request->query()]);
        $title=$documentType === 'pds' ? 'Manage PDS' : 'Manage SALN';

        return view('documents.manage',compact('tab','year','years','search','documentType','requests','indexRoute','title','perPage'));
    }
}
