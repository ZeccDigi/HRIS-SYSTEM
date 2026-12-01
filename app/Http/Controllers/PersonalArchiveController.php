<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Services\PersonalArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonalArchiveController extends Controller
{
    public function index(Request $request, PersonalArchiveService $service)
    {
        $request->validate(['tab' => 'nullable|string|max:40', 'search' => 'nullable|string|max:150']);
        $tabs = $service->categories($request->user());
        abort_unless($tabs, 403);
        $tab = $request->query('tab', array_key_first($tabs));
        abort_unless(isset($tabs[$tab]), 403);
        $search = trim((string) $request->query('search', ''));
        $query = $service->accessibleQuery($request->user(), $tab);
        $table = $query->getModel()->getTable();
        $archived = DB::table('personal_archives')->where('user_id', $request->user()->id)->where('category', $tab);
        $records = $query->whereIn($table.'.id', (clone $archived)->select('record_id'))
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($employees) => $employees->where(fn ($names) => $names->where('firstname', 'like', '%'.$search.'%')->orWhere('lastname', 'like', '%'.$search.'%'))))
            ->select($table.'.*')->addSelect(['personally_archived_at' => (clone $archived)->select('archived_at')->whereColumn('record_id', $table.'.id')->limit(1)])
            ->orderByDesc('personally_archived_at')->orderByDesc($table.'.id')->paginate(20)->withQueryString();

        return response()->view('personal-archive', compact('tabs', 'tab', 'records', 'search'))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, string $category, int $record, PersonalArchiveService $service)
    {
        $service->accessibleQuery($request->user(), $category)->findOrFail($record);
        DB::transaction(function () use ($request, $category, $record) {
            DB::table('personal_archives')->upsert([['user_id' => $request->user()->id, 'category' => $category, 'record_id' => $record, 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()]], ['user_id', 'category', 'record_id'], ['archived_at', 'updated_at']);
            AuditLogListener::logActivity('Archive From My View', 'Personal Archive', "Archived {$category} record #{$record} for this account only.", $request->user());
        });

        return back()->with('success', 'Record archived from your view only.');
    }

    public function restore(Request $request, string $category, int $record, PersonalArchiveService $service)
    {
        $service->accessibleQuery($request->user(), $category)->findOrFail($record);
        DB::transaction(function () use ($request, $category, $record) {
            $deleted = DB::table('personal_archives')->where('user_id', $request->user()->id)->where('category', $category)->where('record_id', $record)->delete();
            abort_unless($deleted, 404);
            AuditLogListener::logActivity('Restore To My View', 'Personal Archive', "Restored {$category} record #{$record} for this account only.", $request->user());
        });

        return redirect()->route('personal-archive.index', ['tab' => $category])->with('success', 'Record restored to your view.');
    }
}
