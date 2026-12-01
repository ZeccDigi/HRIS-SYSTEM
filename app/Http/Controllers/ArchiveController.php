<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Models\ActivityAudit;
use App\Models\Announcement;
use App\Models\ArchiveRetention;
use App\Models\CtoRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LocatorSlip;
use App\Models\PdsSnapshot;
use App\Models\SalaryRate;
use App\Models\Saln;
use App\Models\SystemBackup;
use App\Models\TravelOrder;
use App\Models\UtilityOption;
use App\Support\UtilityOptionRegistry;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ArchiveController extends Controller
{
    public const DEFAULT_RETENTION_YEARS = 10;

    public const APPROACHING_DAYS = 90;

    private function categories(): array
    {
        $tabs = [
            'announcements' => 'Announcements',
            'employees' => 'Employees',
            'leave' => 'Leave Applications',
            'locator-slips' => 'Locator Slips',
            'travel-orders' => 'Travel Authorities',
            'cto' => 'CTO/COC',
            'saln' => 'SALN',
            'pds' => 'PDS',
            'kiosk-devices' => 'Kiosk Connections',
            'logs' => 'Logs Audit',
            'utility-leave-types' => 'Leave Types',
            'utility-salary-rates' => 'Salary Rate',
        ];

        if (Schema::hasTable('system_backups') && Schema::hasColumn('system_backups', 'deleted_at')) {
            $tabs['system-backups'] = 'System Backups';
        }

        foreach (UtilityOptionRegistry::groups() as $key => $meta) {
            $tabs['utility-'.$key] = $meta['label'];
        }

        return $tabs;
    }

    private function utilityGroup(string $category): ?string
    {
        $key = str_starts_with($category, 'utility-') ? substr($category, 8) : '';

        return isset(UtilityOptionRegistry::groups()[$key]) ? $key : null;
    }

    private function modelForCategory(string $category): ?string
    {
        return match ($category) {
            'announcements' => Announcement::class,
            'employees' => Employee::class,
            'leave' => LeaveRequest::class,
            'locator-slips' => LocatorSlip::class,
            'travel-orders' => TravelOrder::class,
            'cto' => CtoRequest::class,
            'saln' => Saln::class,
            'pds' => PdsSnapshot::class,
            'system-backups' => SystemBackup::class,
            'logs' => ActivityAudit::class,
            'utility-leave-types' => LeaveType::class,
            'utility-salary-rates' => SalaryRate::class,
            default => $this->utilityGroup($category) ? UtilityOption::class : null,
        };
    }

    private function queryForCategory(string $tab)
    {
        if ($tab === 'kiosk-devices') {
            return DB::table('kiosk_devices')->whereNotNull('deleted_at');
        }
        if ($tab === 'system-backups') {
            if (! Schema::hasTable('system_backups') || ! Schema::hasColumn('system_backups', 'deleted_at')) {
                return SystemBackup::query()->whereRaw('1 = 0');
            }

            return SystemBackup::onlyTrashed()->with('creator');
        }

        return match ($tab) {
            'announcements' => Announcement::onlyTrashed()->with('author.employee'),
            'employees' => Employee::onlyTrashed(),
            'leave' => LeaveRequest::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed(), 'leaveType']),
            'travel-orders' => TravelOrder::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed()]),
            'locator-slips' => LocatorSlip::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed()]),
            'cto' => CtoRequest::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed()]),
            'saln' => Saln::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed()]),
            'pds' => PdsSnapshot::onlyTrashed()->with(['employee' => fn ($query) => $query->withTrashed()]),
            'logs' => ActivityAudit::onlyTrashed(),
            'utility-leave-types' => LeaveType::onlyTrashed(),
            'utility-salary-rates' => SalaryRate::onlyTrashed(),
            default => UtilityOption::onlyTrashed()->where('group_key', $this->utilityGroup($tab)),
        };
    }

    private function retentionMap(string $category, array $recordIds): array
    {
        if (! $recordIds || ! Schema::hasTable('archive_retentions')) {
            return [];
        }

        return ArchiveRetention::query()
            ->where('category', $category)
            ->whereIn('record_id', $recordIds)
            ->get()
            ->keyBy('record_id')
            ->all();
    }

    private function computeRetention(string $category, object $record, ?ArchiveRetention $override): array
    {
        $archivedAt = $record->deleted_at ? Carbon::parse($record->deleted_at) : now();
        $policy = 'standard_10y';
        $reviewDate = $archivedAt->copy()->addYears(self::DEFAULT_RETENTION_YEARS);

        $today = now()->startOfDay();
        $status = 'active';
        if ($reviewDate->copy()->startOfDay()->lte($today)) {
            $status = 'due';
        } elseif ($reviewDate->copy()->startOfDay()->lte($today->copy()->addDays(self::APPROACHING_DAYS))) {
            $status = 'approaching';
        }

        return [
            'category' => $category,
            'policy' => $policy,
            'review_date' => $reviewDate,
            'status' => $status,
            'authorization_reference' => $override?->authorization_reference,
            'notes' => $override?->notes,
        ];
    }

    private function recordSearchBlob(string $tab, object $record): string
    {
        $parts = [
            (string) ($record->id ?? ''),
            (string) ($record->title ?? ''),
            (string) ($record->content ?? ''),
            (string) ($record->name ?? ''),
            (string) ($record->label ?? ''),
            (string) ($record->value ?? ''),
            (string) ($record->ta_number ?? ''),
            (string) ($record->purpose ?? ''),
            (string) ($record->reason ?? ''),
            (string) ($record->destination ?? ''),
            (string) ($record->places_of_travel ?? ''),
            (string) ($record->description ?? ''),
            (string) ($record->module ?? ''),
            (string) ($record->user_name ?? ''),
            (string) ($record->firstname ?? ''),
            (string) ($record->lastname ?? ''),
            (string) ($record->division ?? ''),
            (string) ($record->year ?? ''),
            (string) ($record->filename ?? ''),
            (string) ($record->notes ?? ''),
        ];

        if (isset($record->employee) && $record->employee) {
            $parts[] = trim($record->employee->firstname.' '.$record->employee->lastname);
            $parts[] = (string) ($record->employee->division ?? '');
        }
        if (isset($record->leaveType) && $record->leaveType) {
            $parts[] = (string) $record->leaveType->name;
        }
        if (isset($record->author) && $record->author) {
            $parts[] = (string) ($record->author->display_name ?? '');
        }

        return strtolower(implode(' ', array_filter($parts)));
    }

    public function restore(string $category, int $record): RedirectResponse
    {
        if ($category === 'kiosk-devices') {
            DB::transaction(function () use ($record) {
                $device = DB::table('kiosk_devices')->whereNotNull('deleted_at')->where('id', $record)->lockForUpdate()->first();
                abort_unless($device, 404);
                DB::table('kiosk_devices')->where('id', $record)->update(['deleted_at' => null, 'updated_at' => now()]);
                AuditLogListener::logActivity('Restore Archived Record', 'Archive',
                    "Restored kiosk-devices record #{$record}.", auth()->user());
            });

            return redirect()->route('archive.index', ['tab' => $category])
                ->with('success', 'Record restored successfully.');
        }

        $model = $this->modelForCategory($category) ?? abort(404);

        DB::transaction(function () use ($model, $category, $record) {
            $query = $model::onlyTrashed()->lockForUpdate();
            if ($group = $this->utilityGroup($category)) {
                $query->where('group_key', $group);
            }
            $archived = $query->findOrFail($record);
            $archived->restore();
            AuditLogListener::logActivity('Restore Archived Record', 'Archive',
                "Restored {$category} record #{$archived->id}.", auth()->user());
        });

        return redirect()->route('archive.index', ['tab' => $category])
            ->with('success', 'Record restored successfully.');
    }

    public function index(Request $request): View
    {
        $tabs = $this->categories();
        $tab = $request->query('tab', array_key_first($tabs));
        abort_unless(is_string($tab) && isset($tabs[$tab]), 404);

        $search = trim((string) $request->query('search', ''));
        $retentionFilter = (string) $request->query('retention', 'all');
        if (! in_array($retentionFilter, ['all', 'approaching'], true)) {
            $retentionFilter = 'all';
        }

        $perPage = (int) $request->query('per_page', 5);
        $perPage = in_array($perPage, [5, 10, 20, 50], true) ? $perPage : 5;
        $tenYearCutoff = now()->subYears(self::DEFAULT_RETENTION_YEARS);

        if ($search === '' && $retentionFilter === 'all') {
            $records = $this->queryForCategory($tab)
                ->where('deleted_at', '>', $tenYearCutoff)
                ->orderByDesc('deleted_at')
                ->orderByDesc('id')
                ->paginate($perPage)
                ->withQueryString();
            $overrides = $this->retentionMap($tab, $records->getCollection()->pluck('id')->all());
            $records->getCollection()->transform(function ($record) use ($tab, $overrides) {
                $record->archive_retention = $this->computeRetention($tab, $record, $overrides[$record->id] ?? null);

                return $record;
            });
        } else {
            $all = $this->queryForCategory($tab)
                ->where('deleted_at', '>', $tenYearCutoff)
                ->orderByDesc('deleted_at')
                ->orderByDesc('id')
                ->get();
            $overrides = $this->retentionMap($tab, $all->pluck('id')->all());
            $needle = strtolower($search);

            $filtered = $all->map(function ($record) use ($tab, $overrides) {
                $record->archive_retention = $this->computeRetention($tab, $record, $overrides[$record->id] ?? null);

                return $record;
            })->filter(function ($record) use ($tab, $needle, $retentionFilter) {
                if ($needle !== '' && ! str_contains($this->recordSearchBlob($tab, $record), $needle)) {
                    return false;
                }
                if ($retentionFilter !== 'all' && ($record->archive_retention['status'] ?? 'active') !== $retentionFilter) {
                    return false;
                }

                return true;
            })->values();

            $page = max(1, (int) $request->query('page', 1));
            $records = new \Illuminate\Pagination\LengthAwarePaginator(
                $filtered->forPage($page, $perPage)->values(),
                $filtered->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        return view('archive', compact('tabs', 'tab', 'records', 'search', 'retentionFilter', 'perPage'));
    }

    public function retention(Request $request): View
    {
        $tabs = $this->categories();
        $categoryFilter = (string) $request->query('category', 'all');
        if ($categoryFilter !== 'all' && ! isset($tabs[$categoryFilter])) {
            $categoryFilter = 'all';
        }

        $statusFilter = (string) $request->query('status', 'due');
        if (! in_array($statusFilter, ['due', 'approaching', 'active', 'all'], true)) {
            $statusFilter = 'due';
        }

        $search = trim((string) $request->query('search', ''));
        $needle = strtolower($search);

        $targetCategories = $categoryFilter === 'all' ? array_keys($tabs) : [$categoryFilter];
        $items = collect();

        foreach ($targetCategories as $cat) {
            $rows = $this->queryForCategory($cat)->orderByDesc('deleted_at')->orderByDesc('id')->limit(200)->get();
            $overrides = $this->retentionMap($cat, $rows->pluck('id')->all());

            foreach ($rows as $row) {
                $meta = $this->computeRetention($cat, $row, $overrides[$row->id] ?? null);
                $items->push([
                    'category' => $cat,
                    'category_label' => $tabs[$cat],
                    'record' => $row,
                    'meta' => $meta,
                    'blob' => $this->recordSearchBlob($cat, $row),
                ]);
            }
        }

        $counts = [
            'total' => $items->count(),
            'active' => $items->where('meta.status', 'active')->count(),
            'approaching' => $items->where('meta.status', 'approaching')->count(),
            'due' => $items->where('meta.status', 'due')->count(),
        ];

        $filtered = $items->filter(function ($item) use ($statusFilter, $needle) {
            if ($needle !== '' && ! str_contains($item['blob'], $needle)) {
                return false;
            }
            if ($statusFilter !== 'all' && $item['meta']['status'] !== $statusFilter) {
                return false;
            }

            return true;
        })->sortBy(function ($item) {
            $priority = match ($item['meta']['status']) {
                'due' => 0,
                'approaching' => 1,
                'active' => 2,
                'permanent' => 3,
                default => 4,
            };

            return [$priority, $item['meta']['review_date']?->timestamp ?? PHP_INT_MAX];
        })->values();

        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 5);
        $perPage = in_array($perPage, [5, 10, 20, 50], true) ? $perPage : 5;
        $entries = new \Illuminate\Pagination\LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('archive-retention', compact('tabs', 'entries', 'counts', 'categoryFilter', 'statusFilter', 'search', 'perPage'));
    }

    public function updateRetention(Request $request, string $category, int $record): RedirectResponse
    {
        $tabs = $this->categories();
        abort_unless(isset($tabs[$category]), 404);

        $validated = $request->validate([
            'authorization_reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! Schema::hasTable('archive_retentions')) {
            return back()->with('error', 'Archive retention table is not migrated yet. Run php artisan migrate.');
        }

        $target = $this->queryForCategory($category)->where('id', $record)->first();
        abort_unless($target, 404);

        $archivedAt = $target->deleted_at ? Carbon::parse($target->deleted_at) : now();
        $reviewDate = $archivedAt->copy()->addYears(self::DEFAULT_RETENTION_YEARS)->toDateString();

        ArchiveRetention::updateOrCreate(
            ['category' => $category, 'record_id' => $record],
            [
                'retention_policy' => 'standard_10y',
                'review_date' => $reviewDate,
                'authorization_reference' => $validated['authorization_reference'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $request->user()->id,
            ]
        );

        AuditLogListener::logActivity(
            'Update Archive Retention',
            'Archive',
            "Updated NAP retention reference for {$category} #{$record}.",
            $request->user()
        );

        return back()->with('success', 'Retention reference updated successfully.');
    }

    public function dispose(Request $request, string $category, int $record): RedirectResponse
    {
        $tabs = $this->categories();
        abort_unless(isset($tabs[$category]), 404);

        $validated = $request->validate([
            'authorization_reference' => ['required', 'string', 'max:255'],
        ], [
            'authorization_reference.required' => 'Enter the NAP / agency authorization reference before permanently deleting this record.',
        ]);

        $target = $this->queryForCategory($category)->where('id', $record)->first();
        abort_unless($target, 404);

        $meta = $this->computeRetention($category, $target, null);
        if ($meta['status'] !== 'due') {
            return back()->with('error', 'Only archived records past their 10-year retention period can be permanently deleted.');
        }

        $authRef = trim($validated['authorization_reference']);
        $label = (string) ($target->ta_number ?? $target->title ?? $target->filename ?? $target->name ?? $target->label ?? ('Record #'.$record));

        DB::transaction(function () use ($category, $record, $target, $authRef, $label, $request) {
            if ($category === 'kiosk-devices') {
                DB::table('kiosk_devices')->whereNotNull('deleted_at')->where('id', $record)->delete();
            } else {
                if ($category === 'system-backups' && $target instanceof SystemBackup) {
                    $disk = \Illuminate\Support\Facades\Storage::disk($target->disk ?: \App\Services\SystemBackupService::DISK);
                    if ($disk->exists($target->filename)) {
                        $disk->delete($target->filename);
                    }
                }
                $model = $this->modelForCategory($category) ?? abort(404);
                $query = $model::onlyTrashed()->lockForUpdate();
                if ($group = $this->utilityGroup($category)) {
                    $query->where('group_key', $group);
                }
                $query->findOrFail($record)->forceDelete();
            }

            if (Schema::hasTable('archive_retentions')) {
                ArchiveRetention::where('category', $category)->where('record_id', $record)->delete();
            }

            AuditLogListener::logActivity(
                'Dispose Archived Record',
                'Archive Retention',
                "Permanently disposed {$category} #{$record} ({$label}) past 10-year retention. NAP Ref: {$authRef}.",
                $request->user()
            );
        });

        return back()->with('success', "Record #{$record} permanently deleted (NAP Ref: {$authRef}).");
    }
}
