<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Models\DocumentRemarkHistory;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use App\Services\PdsSnapshotService;
use Illuminate\Support\Facades\DB;

class PdsSectionReviewController extends Controller
{
    private const SECTION_NAMES = [
        'Personal Information',
        'Family Background',
        'Educational Background',
        'Civil Service Eligibility',
        'Work Experience',
        'Voluntary Work',
        'Training',
        'Other Information',
        'References',
        'Questionnaire',
    ];

    public function store(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'section_name' => ['required', 'string', Rule::in(self::SECTION_NAMES)],
            'status' => 'required|in:approved,rejected',
            'remarks' => [
                Rule::requiredIf($request->input('status') === 'rejected'),
                'nullable',
                'string',
            ],
        ]);

        $year = $this->reviewYear($employee);
        if ($year !== (int) now()->year || $year !== (int) ($employee->pds_record_year ?? now()->year)) {
            app(PdsSnapshotService::class)->reviewHistorical($employee, $year, $validated['section_name'], $validated['status'], $validated['remarks'] ?? null);
            $this->recordRemarkHistory($employee->id, $year, $validated['section_name'], $validated['status'], $validated['remarks'] ?? null);
            AuditLogListener::logActivity('Review PDS Section', 'Employees', "Reviewed {$year} {$validated['section_name']} for employee #{$employee->id}: {$validated['status']}.", auth()->user());
            return back()->with('success', "{$year} PDS section review saved.");
        }

        DB::transaction(function () use ($employee, $validated, $year) {
        $employee->newQuery()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
        $review = $employee->pdsSectionReviews()->where('section_name', $validated['section_name'])->lockForUpdate()->first();
        abort_unless($review && $review->status === 'pending', 409, 'This section has no pending update to review.');
        $review = $employee->pdsSectionReviews()->firstOrNew([
            'section_name' => $validated['section_name'],
        ]);

        $review->fill([
            'status' => $validated['status'],
            'remarks' => $validated['status'] === 'approved' ? null : ($validated['remarks'] ?? null),
            'reviewed_by_id' => auth()->id(),
        ]);

        if ($validated['status'] === 'approved') {
            $review->changed_fields = [];
        }

            $review->save();
            $this->recordRemarkHistory($employee->id, $year, $validated['section_name'], $validated['status'], $validated['remarks'] ?? null);
            if ($validated['status'] === 'approved') {
                app(PdsSnapshotService::class)->publishSections($employee, [$validated['section_name']]);
            }
            app(PdsSnapshotService::class)->syncLiveDraft($employee);
        });

        AuditLogListener::logActivity(
            'Review PDS Section',
            'Employees',
            'Reviewed PDS section (' . $validated['section_name'] . ') for employee ' . trim(($employee->firstname ?? '') . ' ' . ($employee->lastname ?? '')) . ' - Status: ' . ucfirst($validated['status']),
            auth()->user()
        );

        return back()->with('success', 'Review for ' . $validated['section_name'] . ' saved successfully.');
    }

    public function approveAll(Employee $employee)
    {
        $remarks = request()->validate([
            'remarks' => ['nullable', 'string'],
        ])['remarks'] ?? null;

        $year = $this->reviewYear($employee);
        if ($year !== (int) now()->year || $year !== (int) ($employee->pds_record_year ?? now()->year)) {
            $snapshotService = app(PdsSnapshotService::class);
            $pendingSections = $snapshotService->draftForYear($employee, $year)->pdsSectionReviews
                ->where('status', 'pending')
                ->pluck('section_name')
                ->all();
            $snapshotService->reviewHistorical($employee, $year, null, 'approved', $remarks);
            foreach ($pendingSections as $sectionName) {
                $this->recordRemarkHistory($employee->id, $year, $sectionName, 'approved', $remarks);
            }
            AuditLogListener::logActivity('Approve All PDS Sections', 'Employees', "Approved pending {$year} PDS sections for employee #{$employee->id}.", auth()->user());
            return back()->with('success', "Pending {$year} PDS sections approved.");
        }

        DB::transaction(function () use ($employee, $remarks, $year) {
        $employee->newQuery()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
        $sections = $employee->pdsSectionReviews()->where('status', 'pending')->lockForUpdate()->pluck('section_name')->all();
        abort_if(empty($sections), 409, 'There are no pending PDS updates to approve.');
        foreach ($sections as $sectionName) {
            $employee->pdsSectionReviews()->updateOrCreate(
                ['section_name' => $sectionName],
                [
                    'status' => 'approved',
                    'remarks' => null,
                    'changed_fields' => [],
                    'reviewed_by_id' => auth()->id(),
                ]
            );
            $this->recordRemarkHistory($employee->id, $year, $sectionName, 'approved', $remarks);
        }

        app(PdsSnapshotService::class)->publishSections($employee, $sections);
        app(PdsSnapshotService::class)->syncLiveDraft($employee);
        });

        AuditLogListener::logActivity(
            'Approve All PDS Sections',
            'Employees',
            'Approved all PDS sections for employee ' . trim(($employee->firstname ?? '') . ' ' . ($employee->lastname ?? '')),
            auth()->user()
        );

        return back()->with('success', 'All pending PDS sections have been approved successfully.');
    }

    public function rejectAll(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:2000'],
            'section_remarks' => ['nullable', 'array'],
            'section_remarks.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $sectionRemarks = collect($validated['section_remarks'] ?? [])
            ->map(fn ($text) => trim((string) $text))
            ->filter(fn ($text) => $text !== '')
            ->all();
        $overallRemark = trim((string) ($validated['remarks'] ?? ''));

        if ($sectionRemarks === [] && $overallRemark === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'remarks' => 'Please enter remarks for at least one section before returning.',
            ]);
        }

        $year = $this->reviewYear($employee);
        if ($year !== (int) now()->year || $year !== (int) ($employee->pds_record_year ?? now()->year)) {
            $snapshotService = app(PdsSnapshotService::class);
            if ($sectionRemarks !== []) {
                foreach ($sectionRemarks as $sectionName => $remarkText) {
                    $snapshotService->reviewHistorical($employee, $year, $sectionName, 'rejected', $remarkText);
                    $this->recordRemarkHistory($employee->id, $year, $sectionName, 'rejected', $remarkText);
                }
            } else {
                $pendingSections = $snapshotService->draftForYear($employee, $year)->pdsSectionReviews
                    ->where('status', 'pending')
                    ->pluck('section_name')
                    ->all();
                $snapshotService->reviewHistorical($employee, $year, null, 'rejected', $overallRemark);
                foreach ($pendingSections as $sectionName) {
                    $this->recordRemarkHistory($employee->id, $year, $sectionName, 'rejected', $overallRemark);
                }
            }
            AuditLogListener::logActivity('Reject All PDS Sections', 'Employees', "Returned pending {$year} PDS sections for employee #{$employee->id}.", auth()->user());
            return back()->with('success', "Pending {$year} PDS sections returned.");
        }

        DB::transaction(function () use ($employee, $sectionRemarks, $overallRemark, $year) {
            $employee->newQuery()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $sections = $employee->pdsSectionReviews()->where('status', 'pending')->lockForUpdate()->pluck('section_name')->all();
            abort_if(empty($sections), 409, 'There are no pending PDS updates to return.');
            foreach ($sections as $sectionName) {
                $remark = $sectionRemarks[$sectionName] ?? ($overallRemark !== '' ? $overallRemark : null);
                $employee->pdsSectionReviews()->updateOrCreate(
                    ['section_name' => $sectionName],
                    [
                        'status' => 'rejected',
                        'remarks' => $remark,
                        'reviewed_by_id' => auth()->id(),
                    ]
                );
                $this->recordRemarkHistory($employee->id, $year, $sectionName, 'rejected', $remark);
            }
            app(PdsSnapshotService::class)->syncLiveDraft($employee);
        });

        AuditLogListener::logActivity(
            'Reject All PDS Sections',
            'Employees',
            'Returned pending PDS sections for employee ' . trim(($employee->firstname ?? '') . ' ' . ($employee->lastname ?? '')),
            auth()->user()
        );

        return back()->with('success', 'PDS updates have been returned for revision.');
    }

    private function reviewYear(Employee $employee): int
    {
        request()->validate(['year' => ['nullable', 'integer']]);
        $year = (int) request('year', now()->year);
        abort_unless(app(PdsSnapshotService::class)->hasYear($employee, $year), 422);
        abort_if(app(PdsSnapshotService::class)->isArchivedForYear($employee, $year), 409, 'Restore this PDS year before reviewing it.');
        return $year;
    }

    private function recordRemarkHistory(int $employeeId, int $year, string $sectionName, string $status, ?string $remarks): void
    {
        $clean = trim((string) $remarks);
        if ($clean === '' || ! Schema::hasTable('document_remark_histories')) {
            return;
        }

        DocumentRemarkHistory::create([
            'employee_id' => $employeeId,
            'document_type' => 'pds',
            'record_year' => $year,
            'section_name' => $sectionName,
            'action' => $status === 'rejected' ? 'returned' : $status,
            'remarks' => $clean,
            'reviewed_by_id' => auth()->id(),
        ]);
    }
}
