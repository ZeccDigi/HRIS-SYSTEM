<?php

namespace App\Http\Controllers;

use App\Models\CtoRequest;
use App\Models\DtrRecord;
use App\Models\Employee;
use App\Models\EmployeeReportSnapshot;
use App\Models\LeaveCredit;
use App\Models\LeaveRequest;
use App\Models\LocatorSlip;
use App\Models\PdsSnapshot;
use App\Models\RetirementRecord;
use App\Models\Saln;
use App\Models\TravelOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->toDateString();
        $firstDay = now()->startOfYear()->toDateString();

        $selectedType = $request->query('type', 'hr_overview');
        $from = $this->validDate($request->query('from'), $firstDay);
        $to = $this->validDate($request->query('to'), $today);
        $reportYear = max(2000, min((int) now()->year, (int) $request->query('year', Carbon::parse($to)->year)));
        $division = trim((string) $request->query('division', 'All Divisions'));
        $division = $division !== '' ? $division : 'All Divisions';
        $employmentStatus = $request->query('employment_status', 'All Employment Status');
        $databaseEmploymentStatus = $this->databaseEmploymentStatus($employmentStatus);
        $reportDivision = $division;
        $reportEmploymentStatus = $databaseEmploymentStatus;

        if (Carbon::parse($from)->gt(Carbon::parse($to))) {
            [$from, $to] = [$to, $from];
        }
        $lastAllowedDate = now()->endOfYear()->toDateString();
        $from = min($from, $lastAllowedDate);
        $to = min($to, $lastAllowedDate);

        $divisions = Employee::query()
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->distinct()
            ->orderBy('division')
            ->pluck('division')
            ->map(fn ($division) => trim((string) $division))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($division !== 'All Divisions' && ! in_array($division, $divisions, true)) {
            $divisions[] = $division;
            sort($divisions);
        }

        $employmentStatuses = Employee::query()
            ->whereNotNull('employment_status')
            ->where('employment_status', '!=', '')
            ->distinct()
            ->orderBy('employment_status')
            ->pluck('employment_status')
            ->map(fn ($status) => $this->displayEmploymentStatus($status))
            ->unique()
            ->values()
            ->all();

        $employees = $this->employeeBaseQuery($reportDivision, $reportEmploymentStatus)
            ->with(['user', 'pdsPersonal', 'leaveCredits.leaveType'])
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->get();

        $reportTypes = $this->reportTypes();
        $reportGroups = $this->reportGroups();
        $selectedType = in_array($selectedType, array_column($reportTypes, 'value'), true) ? $selectedType : 'hr_overview';
        $selectedCategory = collect($reportGroups)
            ->first(fn (array $group) => collect($group['reports'])->contains('value', $selectedType))['value'] ?? 'employee';

        $reportData = [
            'selectedType' => $selectedType,
            'selectedCategory' => $selectedCategory,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'year' => $reportYear,
                'division' => $division,
                'employmentStatus' => $this->displayEmploymentStatus($employmentStatus),
            ],
            'divisions' => $divisions,
            'employmentStatuses' => $employmentStatuses,
            'reportTypes' => $reportTypes,
            'reportGroups' => $reportGroups,
            'reports' => [
                'hr_overview' => $this->employeeReport(
                    Carbon::parse($to),
                    $reportDivision,
                    $reportEmploymentStatus
                ),
                'employee_compliance' => $this->employeeComplianceReport($employees, Carbon::parse($to)->year),
                'employee_loyalty_awards' => $this->employeeLoyaltyAwardsReport($employees, $reportYear),
                'employee_retirement' => $this->employeeRetirementReport($employees, $reportDivision, $reportEmploymentStatus, $reportYear),
                'employee_education' => $this->employeeEducationReport($employees, Carbon::parse($to)->year),
                'employee_birthdays' => $this->employeeBirthdayReport($employees, $from, $to),
                'leave_report' => $this->leaveReport($reportDivision, $reportEmploymentStatus, $from, $to),
                'travel_authority' => $this->travelReport($reportDivision, $reportEmploymentStatus, $from, $to),
                'travel_tar' => $this->travelReport($reportDivision, $reportEmploymentStatus, $from, $to, true),
                'attendance_summary' => $this->attendanceReport($employees, $from, $to),
                'attendance_tardiness' => $this->attendanceTardinessReport($employees, $from, $to),
                'attendance_awards' => $this->attendanceAwardsReport($employees, $from, $to),
                'leave_monetization' => $this->leaveMonetizationReport($reportDivision, $reportEmploymentStatus, $from, $to),
                'leave_mandatory_missing' => $this->missingMandatoryLeaveReport($employees, Carbon::parse($to)->year),
                'locator_frequency' => $this->locatorFrequencyReport($reportDivision, $reportEmploymentStatus, $from, $to),
                'leave_balance' => $this->leaveBalanceReport($employees, Carbon::parse($to)->year),
                'overtime' => $this->overtimeReport($reportDivision, $reportEmploymentStatus, $from, $to),
                'cto' => $this->ctoReport($employees),
            ],
        ];

        $reportData['reports']['overtime_cto'] = $reportData['reports']['overtime'];

        return view('reports.index', compact('reportData'));
    }

    public function print(Request $request): Response
    {
        $reportData = $this->index($request)->getData()['reportData'];
        $selectedType = $reportData['selectedType'];
        $ctoTab = $request->query('cto_tab', 'overtime');

        if ($selectedType === 'overtime_cto') {
            $report = $reportData['reports'][$ctoTab === 'cto' ? 'cto' : 'overtime'] ?? $reportData['reports']['overtime'];
        } else {
            $report = $reportData['reports'][$selectedType] ?? reset($reportData['reports']);
        }

        $reportGroup = collect($reportData['reportGroups'])->firstWhere('value', $reportData['selectedCategory']);
        $reportTypeLabel = $reportGroup['label'] ?? 'HRIS Reports';
        $subReportLabel = collect($reportGroup['reports'] ?? [])->firstWhere('value', $selectedType)['label'] ?? $report['title'];

        if ($selectedType === 'overtime_cto') {
            $subReportLabel = $ctoTab === 'cto' ? 'Compensatory Time-Off (CTO)' : 'Overtime Summary';
        }

        $headerPath = public_path('images/leave-form-header.png');
        $headerImage = file_exists($headerPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($headerPath))
            : null;
        $isWide = count($report['columns'] ?? []) > 6;
        $filename = 'HRIS_'.preg_replace('/[^A-Za-z0-9]+/', '_', $subReportLabel).'_'.now()->format('Ymd').'.pdf';

        $pdf = Pdf::loadView('reports.pdf', compact('reportData', 'report', 'reportTypeLabel', 'subReportLabel', 'headerImage'))
            ->setPaper('a4', $isWide ? 'landscape' : 'portrait');

        return $pdf->stream($filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    private function employeeBaseQuery(string $division, string $employmentStatus)
    {
        return Employee::query()
            ->when($division !== 'All Divisions', fn ($query) => $this->applyDivisionFilter($query, $division))
            ->when($employmentStatus !== 'All Employment Status', fn ($query) => $this->applyEmploymentStatusFilter($query, $employmentStatus));
    }

    private function reportTypes(): array
    {
        return [
            ['value' => 'hr_overview', 'label' => 'Overview', 'filters' => ['dateRange', 'division', 'employmentStatus']],
            ['value' => 'employee_compliance', 'label' => 'PDS & SALN Compliance', 'filters' => ['dateRange']],
            ['value' => 'employee_loyalty_awards', 'label' => 'Loyalty Awards', 'filters' => ['year']],
            ['value' => 'employee_retirement', 'label' => 'Retirement Summary', 'filters' => ['year', 'division', 'employmentStatus']],
            ['value' => 'employee_education', 'label' => 'Education Qualifications', 'filters' => ['dateRange']],
            ['value' => 'employee_birthdays', 'label' => 'Birthday', 'filters' => ['dateRange']],
            ['value' => 'attendance_summary', 'label' => 'Attendance Summary', 'filters' => ['dateRange']],
            ['value' => 'attendance_tardiness', 'label' => 'Tardiness', 'filters' => ['dateRange']],
            ['value' => 'attendance_awards', 'label' => 'Attendance Awards', 'filters' => ['dateRange']],
            ['value' => 'leave_report', 'label' => 'Leave Applications', 'filters' => ['dateRange']],
            ['value' => 'leave_monetization', 'label' => 'Monetization Applications', 'filters' => ['dateRange']],
            ['value' => 'leave_mandatory_missing', 'label' => 'Mandatory/Force Leave Remaining', 'filters' => ['dateRange']],
            ['value' => 'leave_balance', 'label' => 'Leave Balance', 'filters' => ['dateRange']],
            ['value' => 'locator_frequency', 'label' => 'Frequency & Duration', 'filters' => ['dateRange']],
            ['value' => 'travel_authority', 'label' => 'Travel Authority Summary', 'filters' => ['dateRange', 'division', 'employmentStatus']],
            ['value' => 'travel_tar', 'label' => 'TAR Submission Status', 'filters' => ['dateRange', 'division', 'employmentStatus']],
            ['value' => 'overtime_cto', 'label' => 'Overtime & CTO Summary', 'filters' => ['dateRange']],
        ];
    }

    private function reportGroups(): array
    {
        $subReports = collect($this->reportTypes())->keyBy('value');

        return collect([
            ['value' => 'employee', 'label' => 'Employee Reports', 'reports' => ['hr_overview', 'employee_compliance', 'employee_loyalty_awards', 'employee_retirement', 'employee_education', 'employee_birthdays']],
            ['value' => 'attendance', 'label' => 'Attendance Reports', 'reports' => ['attendance_summary', 'attendance_tardiness', 'attendance_awards']],
            ['value' => 'leave', 'label' => 'Leave Reports', 'reports' => ['leave_report', 'leave_monetization', 'leave_mandatory_missing', 'leave_balance']],
            ['value' => 'locator', 'label' => 'Locator Slip Reports', 'reports' => ['locator_frequency']],
            ['value' => 'travel', 'label' => 'Travel Authority Reports', 'reports' => ['travel_authority', 'travel_tar']],
            ['value' => 'overtime_cto', 'label' => 'Overtime & CTO Reports', 'reports' => ['overtime_cto']],
        ])->map(function (array $group) use ($subReports) {
            $group['reports'] = collect($group['reports'])
                ->map(fn (string $value) => $subReports->get($value))
                ->filter()
                ->values()
                ->all();

            return $group;
        })->all();
    }

    private function travelReport(string $division, string $employmentStatus, string $from, string $to, bool $tar = false): array
    {
        $orders = TravelOrder::query()->with('employee')
            ->whereDate('travel_date_start', '<=', $to)
            ->whereDate('travel_date_end', '>=', $from)
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->orderByDesc('travel_date_start')->get();

        $rows = $orders->map(function (TravelOrder $order) use ($tar) {
            $status = ucfirst((string) $order->status);
            if ($tar) {
                $required = $order->is_tar_required ?? true;
                $deadline = $order->visible_tar_deadline;
                $status = match (true) {
                    !$order->is_fully_approved => 'Awaiting TA Approval',
                    !$required => 'Not Required',
                    $order->tar_review_status === 'approved' => 'Approved',
                    $order->tar_review_status === 'returned' || $order->tar_status === 'returned' => 'Returned',
                    $order->tar_status === 'submitted' || $order->tar_submitted_at !== null => 'Submitted',
                    $deadline !== null && now()->gt($deadline->copy()->endOfDay()) => 'Overdue',
                    default => 'Pending',
                };
                $cells = [
                    $order->ta_number ?: '--', $this->employeeName($order->employee),
                    $order->employee?->division ?: '--', $deadline?->format('M d, Y') ?? '--',
                    $order->tar_submitted_at?->format('M d, Y') ?? '--',
                    $order->tar_submitted_at ? ucfirst($order->tar_chief_status ?: 'pending') : '--',
                    $order->tar_submitted_at ? ucfirst($order->tar_rd_status ?: 'pending') : '--', $status,
                ];
            } else {
                $cells = [
                    $order->ta_number ?: '--', $this->employeeName($order->employee),
                    $order->employee?->division ?: '--', $order->travel_date_start?->format('M d, Y') ?? '--',
                    $order->travel_date_end?->format('M d, Y') ?? '--', $order->places_of_travel ?: '--',
                ];
            }
            return $this->row($cells, $order->employee, $order->travel_date_start?->toDateString());
        })->values();
        $counts = $tar ? $rows->countBy(fn ($row) => last($row['cells']))
            : $orders->countBy(fn (TravelOrder $order) => ucfirst((string) $order->status));

        return $this->reportPayload(
            $tar ? 'TAR Submission Status' : 'Travel Authority Summary',
            [$this->metric('Total Records', $orders->count(), 'blue', 'calendar'),
                $this->metric('Approved', $counts->get('Approved', 0), 'green', 'check'),
                $this->metric($tar ? 'Overdue' : 'Pending', $counts->get($tar ? 'Overdue' : 'Pending', 0), 'amber', 'clock')],
            $tar ? 'TAR Status' : 'TA Status', $this->bars($counts),
            $tar ? ['TA Stamp', 'Employee', 'Division', 'TAR Deadline', 'Date Submitted', 'Chief', 'Regional Director', 'TAR Status']
                : ['TA Stamp', 'Employee', 'Division', 'Travel From', 'Travel To', 'Destination'],
            $rows->all(), $orders->pluck('employee')->filter()
        );
    }

    private function employeeComplianceReport(Collection $employees, int $year): array
    {
        $employees->loadMissing(['pdsSectionReviews', 'pdsPersonal']);
        $employeeIds = $employees->pluck('id');
        $pds = PdsSnapshot::query()->where('year', $year)->whereIn('employee_id', $employeeIds)->get()->keyBy('employee_id');
        $salns = Saln::query()
            ->whereYear('as_of_date', $year)
            ->whereIn('employee_id', $employeeIds)
            ->orderByDesc('submitted_at')
            ->get()
            ->groupBy('employee_id')
            ->map->first();
        $rows = $employees->map(function (Employee $employee) use ($pds, $salns, $year) {
            $pdsRecord = $pds->get($employee->id);
            $saln = $salns->get($employee->id);
            $useLive = $year === (int) now()->year && $year === (int) ($employee->pds_record_year ?? now()->year);
            $pdsDate = $pdsRecord?->submitted_at ?? $pdsRecord?->created_at ?? ($useLive ? $employee->pdsPersonal?->created_at : null);
            $reviews = $useLive ? $employee->pdsSectionReviews : collect($pdsRecord?->reviews ?? []);
            $pdsComplete = app(\App\Services\PdsCompletionService::class)->summary($reviews)['status'] === 'approved';
            $salnDate = $saln?->submitted_at ?? $saln?->created_at;

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                $pdsDate?->format('M d, Y') ?? 'Not Submitted',
                !$pdsDate ? 'Not Submitted' : ($pdsComplete ? 'Complete' : 'Incomplete'),
                $salnDate?->format('M d, Y') ?? 'Not Submitted',
                !$salnDate ? 'Not Submitted' : ($saln->review_status === 'approved' ? 'Complete' : 'Incomplete'),
            ], $employee);
        })->values();

        return $this->reportPayload(
            "PDS & SALN Compliance — {$year}",
            [
                $this->metric('Employees', $employees->count(), 'blue', 'users'),
                $this->metric('Missing PDS', $rows->where('cells.2', 'Not Submitted')->count(), 'red', 'x'),
                $this->metric('Missing SALN', $rows->where('cells.4', 'Not Submitted')->count(), 'red', 'x'),
                $this->metric('Complete', $rows->filter(fn ($row) => $row['cells'][3] === 'Complete' && $row['cells'][5] === 'Complete')->count(), 'green', 'check'),
            ],
            'Compliance by Division',
            $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned')),
            ['Employee', 'Division', 'PDS Submitted', 'PDS Status', 'SALN Submitted', 'SALN Status'],
            $rows->all(),
            $employees,
            [
                $this->chart('PDS Submission', 'doughnut', [
                    ['label' => 'Submitted', 'value' => $rows->where('cells.2', '!=', 'Not Submitted')->count(), 'color' => '#0038a8'],
                    ['label' => 'Not Submitted', 'value' => $rows->where('cells.2', 'Not Submitted')->count(), 'color' => '#bfdbfe'],
                ]),
                $this->chart('SALN Submission', 'doughnut', [
                    ['label' => 'Submitted', 'value' => $rows->where('cells.4', '!=', 'Not Submitted')->count(), 'color' => '#0038a8'],
                    ['label' => 'Not Submitted', 'value' => $rows->where('cells.4', 'Not Submitted')->count(), 'color' => '#bfdbfe'],
                ]),
                $this->chart('Employees by Division', 'bar', $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned'))),
            ]
        );
    }

    private function employeeLoyaltyAwardsReport(Collection $employees, int $year): array
    {
        $asOf = Carbon::create($year, 12, 31)->endOfDay();
        $withServiceDate = $employees->filter(fn (Employee $employee) => $employee->service_start_date);
        $rows = $withServiceDate->map(function (Employee $employee) use ($asOf) {
            $years = $employee->service_start_date->gt($asOf)
                ? 0
                : (int) floor($employee->service_start_date->diffInYears($asOf));
            $milestone = $years >= 20 ? '20-Year Loyalty Award' : ($years >= 10 ? '10-Year Loyalty Award' : 'N/A');
            $qualification = $years >= 10 ? 'Qualified' : 'Unqualified';

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                $employee->service_start_date->format('M d, Y'),
                (string) $years,
                $milestone,
                $qualification,
            ], $employee);
        })->sortByDesc(fn ($row) => (int) $row['cells'][3])->values();

        return $this->reportPayload(
            "Loyalty Awards — {$year}",
            [
                $this->metric('10+ Years', $rows->filter(fn ($row) => (int) $row['cells'][3] >= 10)->count(), 'blue', 'calendar'),
                $this->metric('20+ Years', $rows->filter(fn ($row) => (int) $row['cells'][3] >= 20)->count(), 'green', 'check'),
                $this->metric('Qualified', $rows->where('cells.5', 'Qualified')->count(), 'green', 'check'),
                $this->metric('Missing Start Date', $employees->count() - $withServiceDate->count(), 'amber', 'clock'),
            ],
            'Service Years by Employee',
            $rows->map(fn ($row) => ['label' => $this->abbreviateLabel($row['cells'][0]), 'fullLabel' => $row['cells'][0], 'value' => (int) $row['cells'][3]])->all(),
            ['Employee', 'Division', 'Service Start', 'Years in Service', 'Award Milestone', 'Qualification'],
            $rows->all(),
            $withServiceDate,
            [
                $this->chart('Years in Service', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (int) $row['cells'][3]])),
                $this->chart('Loyalty Qualification', 'doughnut', $this->countCells($rows, 5)),
                $this->chart('Loyalty Awards by Division', 'bar', $this->bars($rows->where('cells.5', 'Qualified')->countBy('division'))),
            ]
        );
    }

    private function employeeRetirementReport(Collection $employees, string $division, string $employmentStatus, int $year): array
    {
        $asOf = Carbon::create($year, 12, 31)->endOfDay();
        $records = Schema::hasTable('retirement_records')
            ? RetirementRecord::query()
                ->with(['employee' => fn ($q) => $q->withTrashed()->with('pdsPersonal')])
                ->whereHas('employee', fn ($q) => $this->applyEmployeeFilters($q->withTrashed(), $division, $employmentStatus))
                ->orderByDesc('retirement_date')
                ->get()
            : collect();

        $recordedByEmployee = $records->keyBy('employee_id');
        $rows = collect();
        $includedEmployees = collect();

        foreach ($records as $record) {
            $emp = $record->employee;
            if (! $emp) {
                continue;
            }
            $dobRaw = $emp->pdsPersonal?->date_of_birth;
            $dobLabel = '--';
            if ($dobRaw) {
                try {
                    $dobLabel = Carbon::parse($dobRaw)->format('M d, Y');
                } catch (\Throwable) {
                    $dobLabel = '--';
                }
            }
            $rows->push($this->row([
                $this->employeeName($emp),
                $emp->division ?: 'N/A',
                $dobLabel,
                $record->age_at_retirement !== null ? (string) $record->age_at_retirement : '--',
                $record->years_in_service !== null ? (string) $record->years_in_service : '--',
                $record->retirement_date?->format('M d, Y') ?? '--',
                'Retired — '.$record->retirement_type,
            ], $emp));
            $includedEmployees->push($emp);
        }

        foreach ($employees as $employee) {
            if ($recordedByEmployee->has($employee->id) || ! $employee->pdsPersonal?->date_of_birth) {
                continue;
            }
            try {
                $dob = Carbon::parse($employee->pdsPersonal->date_of_birth);
            } catch (\Throwable) {
                continue;
            }
            $age = $dob->gt($asOf) ? 0 : (int) floor($dob->diffInYears($asOf));
            if ($age < 55) {
                continue;
            }

            $classification = $age >= 65
                ? 'Compulsory (65+)'
                : ($age >= 60 ? 'Optional Eligible (60–64)' : 'Approaching (55–59)');

            $years = $employee->service_start_date && $employee->service_start_date->lte($asOf)
                ? (string) floor($employee->service_start_date->diffInYears($asOf))
                : '--';

            $projectedDate = $dob->copy()->addYears(65)->format('M d, Y');

            $rows->push($this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                $dob->format('M d, Y'),
                (string) $age,
                $years,
                $projectedDate,
                $classification,
            ], $employee));
            $includedEmployees->push($employee);
        }

        $compulsoryCount = $rows->where('cells.6', 'Compulsory (65+)')->count();
        $optionalCount = $rows->where('cells.6', 'Optional Eligible (60–64)')->count();
        $approachingCount = $rows->where('cells.6', 'Approaching (55–59)')->count();

        return $this->reportPayload(
            "Retirement Summary — {$year}",
            [
                $this->metric('Recorded Retirements', $records->count(), 'blue', 'users'),
                $this->metric('Compulsory (65+)', $compulsoryCount, 'red', 'clock'),
                $this->metric('Optional Eligible (60–64)', $optionalCount, 'amber', 'calendar'),
                $this->metric('Approaching (55–59)', $approachingCount, 'green', 'check'),
            ],
            'Retirement Classification',
            $this->countCells($rows, 6)->all(),
            ['Employee', 'Division', 'Date of Birth', 'Age', 'Years in Service', 'Retirement / Target Date', 'Classification'],
            $rows->all(),
            $includedEmployees->unique('id')->values(),
            [
                $this->chart('Retirement Classification', 'doughnut', $this->countCells($rows, 6)),
                $this->chart('Retirements & Eligibility by Division', 'bar', $this->bars($rows->countBy('division'))),
            ]
        );
    }

    private function attendanceAwardsReport(Collection $employees, string $from, string $to): array
    {
        $absences = DtrRecord::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereRaw('LOWER(status) = ?', ['absent'])
            ->get()
            ->countBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($absences) {
            $absenceCount = (int) $absences->get($employee->id, 0);
            $qualification = $absenceCount === 0 ? 'Qualified' : 'Unqualified';

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                (string) $absenceCount,
                $qualification,
            ], $employee);
        })->sortBy(fn ($row) => [(int) $row['cells'][2], $row['cells'][0]])->values();

        return $this->reportPayload(
            'Attendance Awards',
            [
                $this->metric('Employees', $employees->count(), 'blue', 'users'),
                $this->metric('Qualified', $rows->where('cells.3', 'Qualified')->count(), 'green', 'check'),
                $this->metric('Unqualified', $rows->where('cells.3', 'Unqualified')->count(), 'amber', 'clock'),
                $this->metric('Total Absences', $rows->sum(fn ($row) => (int) $row['cells'][2]), 'red', 'x'),
            ],
            'Attendance Award Qualification by Division',
            $this->bars($rows->where('cells.3', 'Qualified')->countBy('division')),
            ['Employee', 'Division', 'Absences', 'Qualification'],
            $rows->all(),
            $employees,
            [
                $this->chart('Attendance Award Qualification', 'doughnut', $this->countCells($rows, 3)),
                $this->chart('Qualified by Division', 'bar', $this->bars($rows->where('cells.3', 'Qualified')->countBy('division'))),
                $this->chart('Absences by Employee', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (int) $row['cells'][2]])),
            ]
        );
    }

    private function employeeEducationReport(Collection $employees, int $year): array
    {
        $employees->loadMissing('pdsEducation');
        $employeeIds = $employees->pluck('id');
        $pds = PdsSnapshot::query()
            ->where('year', $year)
            ->whereIn('employee_id', $employeeIds)
            ->get()
            ->keyBy('employee_id');
        $salns = Saln::query()
            ->whereYear('as_of_date', $year)
            ->whereIn('employee_id', $employeeIds)
            ->orderByDesc('submitted_at')
            ->get()
            ->groupBy('employee_id')
            ->map->first();

        $rows = $employees->map(function (Employee $employee) use ($pds, $salns) {
            $education = $employee->pdsEducation
                ->map(function ($record) {
                    $text = strtolower(implode(' ', array_filter([$record->level, $record->course, $record->highest_level])));
                    $rank = str_contains($text, 'doctor') ? 3 : (str_contains($text, 'master') ? 2 : (str_contains($text, 'college') || str_contains($text, 'bachelor') || str_contains($text, 'baccalaureate') ? 1 : 0));

                    return ['record' => $record, 'rank' => $rank];
                })
                ->sortByDesc('rank')
                ->first();

            if (! $education || $education['rank'] === 0) {
                return null;
            }

            $record = $education['record'];
            $qualification = match ($education['rank']) { 3 => 'Doctorate', 2 => "Master's Degree", default => "Bachelor's Degree" };

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                $qualification,
                $record->course ?: 'N/A',
                $record->school_name ?: 'N/A',
                $record->year_graduated ?: 'N/A',
                $pds->has($employee->id) ? 'Submitted' : 'Not Submitted',
                $salns->has($employee->id) ? 'Submitted' : 'Not Submitted',
            ], $employee);
        })->filter()->values();

        $completeRecords = $rows->filter(
            fn (array $row) => $row['cells'][6] === 'Submitted' && $row['cells'][7] === 'Submitted'
        )->count();

        return $this->reportPayload(
            "Education Qualifications — {$year}",
            [
                $this->metric('Doctorate', $rows->where('cells.2', 'Doctorate')->count(), 'blue', 'chart'),
                $this->metric("Master's", $rows->where('cells.2', "Master's Degree")->count(), 'green', 'check'),
                $this->metric("Bachelor's", $rows->where('cells.2', "Bachelor's Degree")->count(), 'blue', 'users'),
                $this->metric('PDS & SALN Submitted', $completeRecords, 'blue', 'users'),
            ],
            'Qualifications',
            $this->bars($rows->countBy(fn ($row) => $row['cells'][2])),
            ['Employee', 'Division', 'Highest Qualification', 'Course/Degree', 'School', 'Year Graduated', 'PDS Status', 'SALN Status'],
            $rows->all(),
            $employees,
            [
                $this->chart('Highest Qualifications', 'doughnut', $this->countCells($rows, 2)),
                $this->chart('Qualifications by Division', 'bar', $this->bars($rows->countBy('division'))),
                $this->chart('Graduation Year', 'bar', $this->countCells($rows, 5)),
            ]
        );
    }

    private function employeeGenderDistributionReport(Collection $employees): array
    {
        $rows = $employees->map(function (Employee $employee) {
            $gender = strtolower(trim((string) $employee->pdsPersonal?->sex));
            $gender = match ($gender) {
                'male', 'm' => 'Male',
                'female', 'f' => 'Female',
                default => 'Not Specified',
            };

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                $gender,
            ], $employee);
        })->sortBy(fn (array $row) => [$row['cells'][2], $row['cells'][0]])->values();

        $male = $rows->where('cells.2', 'Male');
        $female = $rows->where('cells.2', 'Female');
        $notSpecified = $rows->where('cells.2', 'Not Specified');

        return $this->reportPayload(
            'Gender Distribution',
            [
                $this->metric('Employees', $rows->count(), 'blue', 'users'),
                $this->metric('Male', $male->count(), 'blue', 'users'),
                $this->metric('Female', $female->count(), 'blue', 'users'),
                $this->metric('Not Specified', $notSpecified->count(), 'amber', 'clock'),
            ],
            'Gender Distribution',
            $this->countCells($rows, 2),
            ['Employee', 'Division', 'Gender'],
            $rows->all(),
            $employees,
            [
                $this->chart('Gender Distribution', 'doughnut', [
                    ['label' => 'Male', 'value' => $male->count(), 'color' => '#0038a8'],
                    ['label' => 'Female', 'value' => $female->count(), 'color' => '#ec4899'],
                    ['label' => 'Not Specified', 'value' => $notSpecified->count(), 'color' => '#94a3b8'],
                ]),
                $this->chart('Male Employees by Division', 'bar', $this->bars($male->countBy('division'))),
                $this->chart('Female Employees by Division', 'bar', $this->bars($female->countBy('division'))),
            ]
        );
    }

    private function employeeBirthdayReport(Collection $employees, string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();
        $rows = collect();
        $birthdayEmployees = collect();
        foreach ($employees as $employee) {
            if (!$employee->pdsPersonal?->date_of_birth) continue;
            try { $birth = Carbon::parse($employee->pdsPersonal->date_of_birth); }
            catch (\Throwable) { continue; }
            for ($year = $start->year; $year <= $end->year; $year++) {
                $occurrence = Carbon::create($year, $birth->month, 1)->startOfDay();
                if ($birth->day > $occurrence->daysInMonth) continue;
                $occurrence->day($birth->day);
                if ($occurrence->lt($start) || $occurrence->gt($end) || $occurrence->lt($birth)) continue;
                $birthdayEmployees->put($employee->id, $employee);
                $rows->push($this->row([
                    $this->employeeName($employee),
                    $employee->division ?: 'N/A',
                    $occurrence->format('F d, Y'),
                    (string) ($year - $birth->year),
                    $occurrence->isToday() ? 'Birthday Today' : 'Within Selected Period',
                ], $employee, $occurrence->toDateString()));
            }
        }
        $rows = $rows->sortBy('date')->values();
        return $this->reportPayload(
            'Employee Birthdays — '.$start->format('M d, Y').' to '.$end->format('M d, Y'),
            [
                $this->metric('Today', $rows->where('cells.4', 'Birthday Today')->count(), 'green', 'calendar'),
                $this->metric('In Selected Period', $rows->count(), 'blue', 'calendar'),
                $this->metric('Birth Dates Available', $employees->filter(fn ($employee) => $employee->pdsPersonal?->date_of_birth)->count(), 'blue', 'users'),
                $this->metric('Missing Birth Date', $employees->filter(fn ($employee) => !$employee->pdsPersonal?->date_of_birth)->count(), 'amber', 'clock'),
            ],
            'Birthdays by Division',
            $this->bars($birthdayEmployees->countBy('division')),
            ['Employee', 'Division', 'Birthday', 'Age Turning', 'Schedule'],
            $rows->all(),
            $birthdayEmployees->values(),
            [
                $this->chart('Birthday Schedule', 'doughnut', $this->countCells($rows, 4)),
                $this->chart('Birthdays by Division', 'bar', $this->bars($birthdayEmployees->countBy('division'))),
                $this->chart('Birthdays by Day', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][2], 'value' => 1])),
            ]
        );
    }

    private function employeeReport(Carbon $selectedDate, string $division, string $employmentStatus): array
    {
        $snapshotMonth = $selectedDate->copy()->startOfMonth();
        $snapshots = EmployeeReportSnapshot::query()
            ->whereDate('snapshot_month', $snapshotMonth->toDateString())
            ->get()
            ->filter(function (EmployeeReportSnapshot $snapshot) use ($division, $employmentStatus) {
                $data = $snapshot->data ?? [];

                return ($division === 'All Divisions' || trim((string) ($data['division'] ?? '')) === $division)
                    && ($employmentStatus === 'All Employment Status' || $this->sameStatus($this->displayEmploymentStatus($data['employment_status'] ?? null), $this->displayEmploymentStatus($employmentStatus)));
            })
            ->values();

        // Current employee data remains available before the monthly snapshot job runs.
        $missingSnapshot = !EmployeeReportSnapshot::whereDate('snapshot_month', $snapshotMonth->toDateString())->exists();
        if ($selectedDate->isSameMonth(now()) || $missingSnapshot) {
            $capturedIds = $snapshots->pluck('employee_id');
            $liveEmployees = $this->employeeBaseQuery($division, $employmentStatus)
                ->with(['user', 'pdsPersonal'])
                ->whereNotIn('id', $capturedIds)
                ->where(function ($query) use ($selectedDate) {
                    $query->whereDate('service_start_date', '<=', $selectedDate->toDateString())
                        ->orWhere(fn ($q) => $q->whereNull('service_start_date')->whereDate('created_at', '<=', $selectedDate->toDateString()));
                })
                ->get();
            foreach ($liveEmployees as $employee) {
                $snapshots->push(new EmployeeReportSnapshot([
                    'employee_id' => $employee->id,
                    'snapshot_month' => $snapshotMonth,
                    'data' => [
                        'rfid_number' => $employee->rfid_number,
                        'employee_name' => $this->employeeName($employee),
                        'division' => $employee->division,
                        'position' => $employee->position,
                        'employment_status' => $employee->employment_status,
                        'gender' => $employee->pdsPersonal?->sex,
                        'account_status' => $employee->user?->account_status,
                    ],
                ]));
            }
        }

        $rows = $snapshots->map(function (EmployeeReportSnapshot $snapshot) {
            $data = $snapshot->data ?? [];
            $gender = strtolower(trim((string) ($data['gender'] ?? '')));

            return $this->row([
                $data['rfid_number'] ?: 'N/A',
                $data['employee_name'] ?: 'N/A',
                $data['division'] ?: 'N/A',
                $data['position'] ?: 'N/A',
                $this->displayEmploymentStatus($data['employment_status'] ?? null),
                match ($gender) {
                    'male', 'm' => 'Male',
                    'female', 'f' => 'Female',
                    default => 'Not Specified',
                },
                ucfirst(strtolower((string) ($data['account_status'] ?: 'Not Active'))),
            ], null);
        })->values();

        $male = $rows->where('cells.5', 'Male')->count();
        $female = $rows->where('cells.5', 'Female')->count();
        $activeAccounts = $rows->filter(fn (array $row) => strtolower($row['cells'][6]) === 'active')->count();
        $regular = $rows->filter(fn (array $row) => $this->isRegularStatus($row['cells'][4]))->count();
        $employmentItems = collect([
            ['label' => 'Regular', 'shortLabel' => 'REG.', 'value' => $regular, 'color' => '#0038a8'],
            ['label' => 'Job Order', 'shortLabel' => 'J.O.', 'value' => $rows->filter(fn (array $row) => $this->sameStatus($row['cells'][4], 'Job Order'))->count(), 'color' => '#f59e0b'],
            ['label' => 'Contract of Service', 'shortLabel' => 'C.O.S.', 'value' => $rows->filter(fn (array $row) => $this->sameStatus($row['cells'][4], 'Contractual') || $this->sameStatus($row['cells'][4], 'Contract of Service'))->count(), 'color' => '#10b981'],
        ])->filter(fn (array $item) => $item['value'] > 0)->values();

        $report = $this->reportPayload(
            'HR Overview — '.$snapshotMonth->format('F Y'),
            [
                $this->metric('Total Employees', $rows->count(), 'blue', 'users'),
                $this->metric('Active Accounts', $activeAccounts, 'green', 'check'),
                $this->metric('Divisions', $rows->pluck('cells.2')->filter(fn ($value) => $value !== 'N/A')->unique()->count(), 'blue', 'chart'),
                $this->metric('Regular', $regular, 'blue', 'chart'),
            ],
            'Employees by Division',
            $this->bars($rows->countBy(fn (array $row) => $row['cells'][2])),
            ['Employee ID', 'Employee Name', 'Division', 'Position', 'Employment Status', 'Gender', 'Account'],
            $rows->all(),
            collect(),
            [
                $this->chart('Employees by Division', 'bar', $this->bars($rows->countBy(fn (array $row) => $row['cells'][2]))),
                $this->chart('Gender Distribution', 'doughnut', [
                    ['label' => 'Male', 'value' => $male, 'color' => '#0038a8'],
                    ['label' => 'Female', 'value' => $female, 'color' => '#60a5fa'],
                ]),
                $this->chart('Employment Status', 'doughnut', $employmentItems->map(fn ($item) => [
                    'label' => $item['label'],
                    'shortLabel' => $item['shortLabel'],
                    'value' => $item['value'],
                    'color' => $item['color'],
                ])->all()),
            ]
        );

        $total = max($rows->count(), 1);
        $report['gender'] = [
            'total' => $rows->count(),
            'male' => $male,
            'female' => $female,
            'malePercent' => round(($male / $total) * 100),
        ];
        $report['employment'] = [
            'total' => $employmentItems->sum('value'),
            'items' => $employmentItems->map(fn (array $item) => [
                ...$item,
                'percent' => round(($item['value'] / $total) * 100),
            ])->all(),
        ];

        $report['sourceNote'] = $missingSnapshot && !$selectedDate->isSameMonth(now())
            ? 'No saved snapshot for this month. Showing current details of employees whose recorded service had started by the selected date.' : '';
        return $report;
    }

    private function attendanceTardinessReport(Collection $employees, string $from, string $to): array
    {
        $records = DtrRecord::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($records) {
            $employeeRecords = $records->get($employee->id, collect());
            $lateMinutes = $employeeRecords->sum(fn (DtrRecord $record) => $this->lateMinutes($record));
            $undertimeMinutes = $employeeRecords->sum(fn (DtrRecord $record) => $this->undertimeMinutes($record));
            $lateDays = $employeeRecords->filter(fn (DtrRecord $record) => $this->lateMinutes($record) > 0)->count();
            $undertimeDays = $employeeRecords->filter(fn (DtrRecord $record) => $this->undertimeMinutes($record) > 0)->count();

            if ($lateDays === 0 && $undertimeDays === 0) {
                return null;
            }

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                (string) $lateDays,
                number_format($lateMinutes, 3),
                (string) $undertimeDays,
                number_format($undertimeMinutes, 3),
                ($lateDays + $undertimeDays) >= 3 ? 'Frequent Tardiness' : 'Recorded Tardiness',
            ], $employee);
        })->filter()->sortByDesc(fn ($row) => (float) $row['cells'][3] + (float) $row['cells'][5])->values();

        return $this->reportPayload(
            'Attendance Tardiness Report',
            [
                $this->metric('Employees Flagged', $rows->count(), 'amber', 'clock'),
                $this->metric('Frequent Cases', $rows->where('cells.6', 'Frequent Tardiness')->count(), 'red', 'x'),
                $this->metric('Late Minutes', number_format($rows->sum(fn ($row) => (float) $row['cells'][3]), 3), 'amber', 'clock'),
                $this->metric('Undertime Minutes', number_format($rows->sum(fn ($row) => (float) $row['cells'][5]), 3), 'blue', 'chart'),
            ],
            'Tardiness by Division',
            $this->bars($rows->countBy('division')),
            ['Employee', 'Division', 'Late Days', 'Late Minutes', 'Undertime Days', 'Undertime Minutes', 'Classification'],
            $rows->all(),
            $employees,
            [
                $this->chart('Late Minutes by Employee', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (float) $row['cells'][3]])),
                $this->chart('Tardiness Classification', 'doughnut', $this->countCells($rows, 6)),
                $this->chart('Cases by Division', 'bar', $this->bars($rows->countBy('division'))),
            ]
        );
    }

    private function leaveMonetizationReport(string $division, string $employmentStatus, string $from, string $to): array
    {
        $requests = LeaveRequest::query()
            ->with(['employee.pdsPersonal', 'leaveType'])
            ->whereBetween('date_filed', [$from, Carbon::parse($to)->endOfDay()])
            ->where(function ($query) {
                $query->where('is_monetization', true)
                    ->orWhereRaw('LOWER(COALESCE(reason, ?)) LIKE ?', ['', '%monetization%'])
                    ->orWhereHas('leaveType', fn ($leaveType) => $leaveType->whereRaw('LOWER(name) LIKE ?', ['%monetization%']));
            })
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->latest('date_filed')
            ->get();

        $rows = $requests->map(fn (LeaveRequest $leave) => $this->row([
            $this->employeeName($leave->employee),
            $leave->employee?->division ?: 'N/A',
            $leave->leaveType?->name ?: 'N/A',
            $leave->date_filed?->format('M d, Y') ?: 'N/A',
            optional($leave->start_date)->format('M d, Y') ?: 'N/A',
            (string) $leave->duration,
            ucfirst((string) $leave->status),
            $leave->reason ?: 'Monetization of Leave Credits',
        ], $leave->employee, $leave->date_filed?->toDateString()))->values();

        return $this->reportPayload(
            'Leave Monetization Applications',
            [
                $this->metric('Applications', $requests->count(), 'blue', 'chart'),
                $this->metric('Approved', $requests->where('status', 'approved')->count(), 'green', 'check'),
                $this->metric('Pending', $requests->where('status', 'pending')->count(), 'amber', 'clock'),
                $this->metric('Rejected', $requests->where('status', 'rejected')->count(), 'red', 'x'),
            ],
            'Applications by Division',
            $this->bars($requests->countBy(fn (LeaveRequest $leave) => $leave->employee?->division ?: 'Unassigned')),
            ['Employee', 'Division', 'Leave Type', 'Date Filed', 'Effective Date', 'Days', 'Status', 'Purpose'],
            $rows->all(),
            $requests->pluck('employee')->filter(),
            [
                $this->chart('Application Status', 'doughnut', $this->countCells($rows, 6)),
                $this->chart('Applications by Division', 'bar', $this->bars($requests->countBy(fn (LeaveRequest $leave) => $leave->employee?->division ?: 'Unassigned'))),
                $this->chart('Days Requested', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (float) $row['cells'][5]])),
            ]
        );
    }

    private function missingMandatoryLeaveReport(Collection $employees, int $year): array
    {
        $mandatoryType = \App\Models\LeaveType::query()
            ->where(function ($query) {
                $query->whereRaw('LOWER(name) LIKE ?', ['%mandatory%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%force leave%']);
            })
            ->first();
        $entitlement = (float) ($mandatoryType?->days_per_year ?: 5);
        $requests = LeaveRequest::query()
            ->whereYear('start_date', $year)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereHas('leaveType', fn ($query) => $query->where(function ($typeQuery) {
                $typeQuery->whereRaw('LOWER(name) LIKE ?', ['%mandatory%'])
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%force leave%']);
            }))
            ->with('leaveType')
            ->get()
            ->groupBy('employee_id');
        $credits = LeaveCredit::query()
            ->where('year', $year)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->when($mandatoryType, fn ($query) => $query->where('leave_type_id', $mandatoryType->id))
            ->get()
            ->keyBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($requests, $credits, $entitlement, $year) {
            $employeeRequests = $requests->get($employee->id, collect());
            $approvedUsed = (float) $employeeRequests
                ->where('status', 'approved')
                ->sum(fn (LeaveRequest $leave) => $leave->duration);
            $credit = $credits->get($employee->id);
            $used = $credit ? (float) $credit->used : $approvedUsed;
            $remaining = $credit ? (float) $credit->balance : max($entitlement - $approvedUsed, 0);

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                number_format($entitlement, 3),
                number_format($used, 3),
                number_format(max($remaining, 0), 3),
                (string) $employeeRequests->count(),
                (string) $year,
            ], $employee);
        })->sortByDesc(fn ($row) => (float) $row['cells'][4])->values();
        $withRemaining = $rows->filter(fn ($row) => (float) $row['cells'][4] > 0);
        $fullyUsed = $rows->filter(fn ($row) => (float) $row['cells'][4] <= 0);

        return $this->reportPayload(
            "Mandatory/Force Leave Remaining — {$year}",
            [
                $this->metric('Required Employees', $employees->count(), 'blue', 'users'),
                $this->metric('With MFL Remaining', $withRemaining->count(), 'amber', 'clock'),
                $this->metric('Fully Used', $fullyUsed->count(), 'green', 'check'),
                $this->metric('Total Days Remaining', number_format($rows->sum(fn ($row) => (float) $row['cells'][4]), 3), 'blue', 'chart'),
            ],
            'MFL Days Remaining by Division',
            $this->bars($withRemaining->countBy('division')),
            ['Employee', 'Division', 'Entitlement', 'Days Used', 'Days Remaining', 'Applications Filed', 'Year'],
            $rows->all(),
            $employees,
            [
                $this->chart('MFL Utilization', 'doughnut', [
                    ['label' => 'Fully Used', 'value' => $fullyUsed->count(), 'color' => '#10b981'],
                    ['label' => 'With Remaining Days', 'value' => $withRemaining->count(), 'color' => '#f59e0b'],
                ]),
                $this->chart('Remaining Days by Employee', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (float) $row['cells'][4]])),
                $this->chart('Employees with Remaining MFL by Division', 'bar', $this->bars($withRemaining->countBy('division'))),
            ]
        );
    }

    private function locatorFrequencyReport(string $division, string $employmentStatus, string $from, string $to): array
    {
        $slips = LocatorSlip::query()
            ->with(['employee.pdsPersonal'])
            ->whereBetween('date_covered', [$from, $to])
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->get();

        $rows = $slips->groupBy('employee_id')->map(function (Collection $employeeSlips) {
            $employee = $employeeSlips->first()?->employee;
            $durations = $employeeSlips->map(fn (LocatorSlip $slip) => $this->locatorDurationHours($slip));
            $passSlips = $employeeSlips->filter(fn (LocatorSlip $slip) => str_contains(strtolower((string) $slip->type), 'pass'));
            $officialBusiness = $employeeSlips->filter(fn (LocatorSlip $slip) => str_contains(strtolower((string) $slip->type), 'official'));
            $minimumPass = $passSlips->map(fn (LocatorSlip $slip) => $this->locatorDurationHours($slip))->filter(fn ($hours) => $hours > 0)->min();
            $eightHourCount = $durations->filter(fn ($hours) => $hours >= 8)->count();
            $overEightCount = $durations->filter(fn ($hours) => $hours > 8)->count();

            return $this->row([
                $this->employeeName($employee),
                $employee?->division ?: 'N/A',
                (string) $employeeSlips->count(),
                (string) $passSlips->count(),
                (string) $officialBusiness->count(),
                number_format($durations->sum(), 3),
                $minimumPass !== null ? number_format($minimumPass, 3) : 'N/A',
                (string) $eightHourCount,
                (string) $overEightCount,
                $employeeSlips->count() >= 3 ? 'Frequent User' : 'Occasional User',
            ], $employee);
        })->sortByDesc(fn ($row) => (int) $row['cells'][2])->values();

        return $this->reportPayload(
            'Locator Slip Frequency & Duration',
            [
                $this->metric('Employees', $rows->count(), 'blue', 'users'),
                $this->metric('Frequent Users', $rows->where('cells.9', 'Frequent User')->count(), 'amber', 'clock'),
                $this->metric('8-Hour Slips', $rows->sum(fn ($row) => (int) $row['cells'][7]), 'red', 'clock'),
                $this->metric('Over 8 Hours', $rows->sum(fn ($row) => (int) $row['cells'][8]), 'red', 'x'),
            ],
            'Slip Count by Employee',
            $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (int) $row['cells'][2]])->all(),
            ['Employee', 'Division', 'Total Slips', 'Pass Slips', 'Official Business', 'Total Hours', 'Minimum Pass Slip Hours', '8-Hour Slips', 'Over 8 Hours', 'Usage'],
            $rows->all(),
            $slips->pluck('employee')->filter()->unique('id')->values(),
            [
                $this->chart('Slip Count by Employee', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (int) $row['cells'][2]])),
                $this->chart('Locator Type Totals', 'doughnut', [
                    ['label' => 'Pass Slip', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][3])],
                    ['label' => 'Official Business', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][4])],
                ]),
                $this->chart('Total Hours by Employee', 'bar', $rows->map(fn ($row) => ['label' => $row['cells'][0], 'value' => (float) $row['cells'][5]])),
            ]
        );
    }

    private function attendanceReport(Collection $employees, string $from, string $to): array
    {
        $records = DtrRecord::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($records) {
            $employeeRecords = $records->get($employee->id, collect());
            $workingDays = $employeeRecords->pluck('date')->unique()->count();
            $late = $employeeRecords->filter(fn ($record) => $this->lateMinutes($record) > 0)->count();
            $absent = $employeeRecords->filter(fn ($record) => strtolower((string) $record->status) === 'absent')->count();
            $present = max($employeeRecords->count() - $absent, 0);
            $undertime = $employeeRecords->filter(fn ($record) => $this->undertimeMinutes($record) > 0)->count();
            $hours = $employeeRecords->sum(fn ($record) => app(\App\Services\AttendanceCalculator::class)->actualMinutes($record, $employee) / 60);

            return $this->row([
                $this->employeeName($employee),
                $employee->division ?: 'N/A',
                (string) $workingDays,
                (string) $present,
                (string) $absent,
                (string) $late,
                (string) $undertime,
                number_format($hours, 2),
            ], $employee);
        })->values();
        $dailyRecords = DtrRecord::query()
            ->whereBetween('date', [$from, $to])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->groupBy(fn (DtrRecord $record) => $this->formatDate($record->date));

        return $this->reportPayload(
            'Attendance Report',
            [
                $this->metric('Total Employees', $employees->count(), 'blue', 'users'),
                $this->metric('Present', $rows->sum(fn ($row) => (int) $row['cells'][3]), 'green', 'check'),
                $this->metric('Absent', $rows->sum(fn ($row) => (int) $row['cells'][4]), 'red', 'x'),
                $this->metric('Late', $rows->sum(fn ($row) => (int) $row['cells'][5]), 'amber', 'clock'),
                $this->metric('Undertime', $rows->sum(fn ($row) => (int) $row['cells'][6]), 'blue', 'chart'),
            ],
            'Attendance by Division',
            $this->bars($rows->countBy('division')),
            ['Employee', 'Division', 'Working Days', 'Present', 'Absent', 'Late', 'Undertime', 'Total Hours'],
            $rows->all(),
            $employees,
            [
                $this->chart('Daily Attendance Trend', 'line', $dailyRecords->map(fn ($items, $date) => ['label' => $date, 'value' => $items->count()])->values()->all()),
                $this->chart('Attendance Status', 'doughnut', [
                    ['label' => 'Present', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][3]), 'color' => '#10b981'],
                    ['label' => 'Absent', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][4]), 'color' => '#ef4444'],
                    ['label' => 'Late', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][5]), 'color' => '#f59e0b'],
                    ['label' => 'Undertime', 'value' => $rows->sum(fn ($row) => (int) $row['cells'][6]), 'color' => '#3b82f6'],
                ]),
                $this->chart('Attendance by Division', 'bar', $this->bars($rows->countBy('division'))),
            ]
        );
    }

    private function leaveReport(string $division, string $employmentStatus, string $from, string $to): array
    {
        $requests = LeaveRequest::query()
            ->with(['employee.pdsPersonal', 'leaveType', 'regionalDirector', 'hrstaff', 'chief'])
            ->where('is_monetization', false)
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->latest('start_date')
            ->get();

        $rows = $requests->map(function (LeaveRequest $leave) {
            $approver = $leave->regionalDirector ?? $leave->hrstaff ?? $leave->chief;

            return $this->row([
                $this->employeeName($leave->employee),
                $leave->employee?->division ?: 'N/A',
                $leave->leaveType?->name ?: 'N/A',
                optional($leave->start_date)->format('M d, Y') ?: 'N/A',
                optional($leave->end_date)->format('M d, Y') ?: 'N/A',
                (string) $leave->duration,
                ucfirst((string) $leave->status),
                $approver ? $this->employeeName($approver) : 'N/A',
            ], $leave->employee, optional($leave->start_date)->toDateString());
        })->values();

        return $this->reportPayload(
            'Leave Report',
            [
                $this->metric('Filed', $requests->count(), 'blue', 'calendar'),
                $this->metric('Approved', $requests->where('status', 'approved')->count(), 'green', 'check'),
                $this->metric('Pending', $requests->where('status', 'pending')->count(), 'amber', 'clock'),
                $this->metric('Rejected', $requests->where('status', 'rejected')->count(), 'red', 'x'),
                $this->metric('Leave Days', $requests->sum(fn (LeaveRequest $leave) => $leave->duration), 'blue', 'chart'),
            ],
            'Leave by Type',
            $this->bars($requests->countBy(fn (LeaveRequest $leave) => $leave->leaveType?->name ?: 'Unspecified')),
            ['Employee', 'Division', 'Leave Type', 'Date From', 'Date To', 'Days', 'Status', 'Approved By'],
            $rows->all(),
            $requests->pluck('employee')->filter(),
            [
                $this->chart('Leave Applications by Type', 'bar', $this->bars($requests->countBy(fn (LeaveRequest $leave) => $leave->leaveType?->name ?: 'Unspecified'))),
                $this->chart('Leave Status', 'doughnut', [
                    ['label' => 'Approved', 'value' => $requests->where('status', 'approved')->count(), 'color' => '#10b981'],
                    ['label' => 'Pending', 'value' => $requests->where('status', 'pending')->count(), 'color' => '#f59e0b'],
                    ['label' => 'Rejected', 'value' => $requests->where('status', 'rejected')->count(), 'color' => '#ef4444'],
                ]),
                $this->chart('Leave Applications by Division', 'bar', $this->bars($requests->countBy(fn (LeaveRequest $leave) => $leave->employee?->division ?: 'Unassigned'))),
            ]
        );
    }

    private function leaveBalanceReport(Collection $employees, int $year): array
    {
        $currentYear = $year;
        $credits = LeaveCredit::query()
            ->with(['employee.pdsPersonal', 'leaveType'])
            ->where('year', $currentYear)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($credits) {
            $employeeCredits = $credits->get($employee->id, collect());
            $vacation = $this->creditBalance($employeeCredits, 'Vacation');
            $sick = $this->creditBalance($employeeCredits, 'Sick');
            $force = $this->creditBalance($employeeCredits, 'force');
            $special = $this->creditBalance($employeeCredits, 'special privilege');
            $wellness = $this->creditBalance($employeeCredits, 'wellness');
            $other = $employeeCredits->reject(function (LeaveCredit $credit) {
                $name = strtolower($credit->leaveType?->name ?? '');
                return str_contains($name, 'vacation') || str_contains($name, 'sick')
                    || str_contains($name, 'force') || str_contains($name, 'special privilege')
                    || str_contains($name, 'wellness');
            })->sum('balance');

            return $this->row([
                $this->employeeName($employee),
                number_format((float) $vacation, 2),
                number_format((float) $sick, 2),
                number_format((float) $force, 2),
                number_format((float) $special, 2),
                number_format((float) $wellness, 2),
                number_format((float) $other, 2),
            ], $employee);
        })->values();

        return $this->reportPayload(
            'Leave Credits and Entitlements',
            [
                $this->metric('Employees', $employees->count(), 'blue', 'users'),
                $this->metric('Avg Vacation', number_format((float) $rows->avg(fn ($row) => (float) $row['cells'][1]), 2), 'blue', 'chart'),
                $this->metric('Avg Sick', number_format((float) $rows->avg(fn ($row) => (float) $row['cells'][2]), 2), 'green', 'check'),
                $this->metric('Low Credits', $rows->filter(fn ($row) => ((float) $row['cells'][1] + (float) $row['cells'][2]) < 5)->count(), 'amber', 'clock'),
                $this->metric('Year', (string) $currentYear, 'blue', 'calendar'),
            ],
            'Leave Credits and Entitlements by Division',
            $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned')),
            ['Employee', 'Vacation Leave', 'Sick Leave', 'Force Leave', 'Special Privilege Leave', 'Wellness Leave', 'Other Entitlements'],
            $rows->all(),
            $employees,
            [
                $this->chart('Leave Credits and Entitlements by Division', 'bar', $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned'))),
                $this->chart('Leave Credit and Entitlement Totals', 'doughnut', [
                    ['label' => 'Vacation', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][1]), 'color' => '#0038a8'],
                    ['label' => 'Sick', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][2]), 'color' => '#10b981'],
                    ['label' => 'Force Leave', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][3]), 'color' => '#f59e0b'],
                    ['label' => 'Special Privilege Leave', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][4]), 'color' => '#8b5cf6'],
                    ['label' => 'Wellness Leave', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][5]), 'color' => '#06b6d4'],
                    ['label' => 'Other Entitlements', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][6]), 'color' => '#64748b'],
                ]),
                $this->chart('Employees with Leave Credits', 'bar', $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned'))),
            ]
        );
    }

    private function locatorSlipReport(string $division, string $employmentStatus, string $from, string $to): array
    {
        $slips = LocatorSlip::query()
            ->with(['employee.pdsPersonal'])
            ->whereBetween('date_covered', [$from, $to])
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->latest('date_covered')
            ->get();

        $rows = $slips->map(fn (LocatorSlip $slip) => $this->row([
            $this->employeeName($slip->employee),
            $slip->employee?->division ?: 'N/A',
            $this->locatorType($slip->type),
            $this->formatDate($slip->date_covered),
            $slip->purpose ?: 'N/A',
            $slip->destination ?: 'N/A',
            $slip->time_from ? Carbon::parse($slip->time_from)->format('h:i A') : 'N/A',
            $slip->time_to ? Carbon::parse($slip->time_to)->format('h:i A') : 'N/A',
            ucfirst((string) $slip->status),
        ], $slip->employee, $this->dateKey($slip->date_covered)))->values();

        return $this->reportPayload(
            'Locator Slip Report',
            [
                $this->metric('Filed', $slips->count(), 'blue', 'chart'),
                $this->metric('Official Business', $slips->filter(fn ($slip) => str_contains(strtolower((string) $slip->type), 'official'))->count(), 'blue', 'check'),
                $this->metric('Pass Slip', $slips->filter(fn ($slip) => str_contains(strtolower((string) $slip->type), 'pass'))->count(), 'amber', 'clock'),
                $this->metric('Approved', $slips->where('status', 'approved')->count(), 'green', 'check'),
                $this->metric('Pending', $slips->where('status', 'pending')->count(), 'amber', 'clock'),
            ],
            'Locator Slips by Division',
            $this->bars($slips->countBy(fn (LocatorSlip $slip) => $slip->employee?->division ?: 'Unassigned')),
            ['Employee', 'Division', 'Type', 'Date', 'Purpose', 'Destination', 'Time Out', 'Time In', 'Status'],
            $rows->all(),
            $slips->pluck('employee')->filter(),
            [
                $this->chart('Locator Slips by Type', 'doughnut', $this->locatorTypeChart($slips)),
                $this->chart('Locator Slips by Division', 'bar', $this->bars($slips->countBy(fn (LocatorSlip $slip) => $slip->employee?->division ?: 'Unassigned'))),
                $this->chart('Daily Usage', 'line', $slips->groupBy(fn (LocatorSlip $slip) => $this->formatDate($slip->date_covered))->map(fn ($items, $date) => ['label' => $date, 'value' => $items->count()])->values()->all()),
            ]
        );
    }

    private function overtimeReport(string $division, string $employmentStatus, string $from, string $to): array
    {
        $requests = CtoRequest::query()
            ->with(['employee.pdsPersonal'])
            ->where('type', 'earn')
            ->whereBetween('date_start', [$from, $to])
            ->whereHas('employee', fn ($query) => $this->applyEmployeeFilters($query, $division, $employmentStatus))
            ->latest('date_start')
            ->get();

        $rows = $requests->map(fn (CtoRequest $request) => $this->row([
            $this->employeeName($request->employee),
            $request->employee?->division ?: 'N/A',
            optional($request->date_start)->format('M d, Y') ?: 'N/A',
            $request->purpose ?: 'N/A',
            'N/A',
            'N/A',
            number_format((float) $request->hours, 2),
            ucfirst((string) $request->status),
        ], $request->employee, optional($request->date_start)->toDateString()))->values();
        $hoursByDivision = $requests
            ->groupBy(fn (CtoRequest $request) => $request->employee?->division ?: 'Unassigned')
            ->map(fn ($items) => (float) $items->sum('hours'));

        return $this->reportPayload(
            'Overtime Summary',
            [
                $this->metric('Requests', $requests->count(), 'blue', 'chart'),
                $this->metric('Approved', $requests->where('status', 'approved')->count(), 'green', 'check'),
                $this->metric('Pending', $requests->where('status', 'pending')->count(), 'amber', 'clock'),
                $this->metric('Rejected', $requests->where('status', 'rejected')->count(), 'red', 'x'),
            ],
            'Overtime Hours by Division',
            $this->bars($hoursByDivision),
            ['Employee', 'Division', 'Date', 'Purpose', 'Start Time', 'End Time', 'Total Hours', 'Status'],
            $rows->all(),
            $requests->pluck('employee')->filter(),
            [
                $this->chart('OT by Division', 'bar', $this->bars($hoursByDivision)),
                $this->chart('OT Status', 'doughnut', [
                    ['label' => 'Approved', 'value' => $requests->where('status', 'approved')->count(), 'color' => '#10b981'],
                    ['label' => 'Pending', 'value' => $requests->where('status', 'pending')->count(), 'color' => '#f59e0b'],
                    ['label' => 'Rejected', 'value' => $requests->where('status', 'rejected')->count(), 'color' => '#ef4444'],
                ]),
                $this->chart('Hours Rendered', 'line', $requests->groupBy(fn (CtoRequest $request) => optional($request->date_start)->format('M d, Y') ?: 'N/A')->map(fn ($items, $date) => ['label' => $date, 'value' => (float) $items->sum('hours')])->values()->all()),
            ]
        );
    }

    private function ctoReport(Collection $employees): array
    {
        $requests = CtoRequest::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->where('status', 'approved')
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($requests) {
            $employeeRequests = $requests->get($employee->id, collect());
            $earned = (float) $employeeRequests->where('type', 'earn')->sum('hours');
            $used = (float) $employeeRequests->where('type', 'use')->sum('hours');

            return $this->row([
                $this->employeeName($employee),
                number_format($earned, 2),
                number_format($used, 2),
                number_format((float) $employee->cto_balance, 2),
            ], $employee);
        })->values();

        return $this->reportPayload(
            'CTO Summary',
            [
                $this->metric('Employees', $employees->count(), 'blue', 'users'),
                $this->metric('CTO Earned', number_format($rows->sum(fn ($row) => (float) $row['cells'][1]), 2), 'green', 'check'),
                $this->metric('CTO Used', number_format($rows->sum(fn ($row) => (float) $row['cells'][2]), 2), 'amber', 'clock'),
                $this->metric('Remaining', number_format($rows->sum(fn ($row) => (float) $row['cells'][3]), 2), 'blue', 'chart'),
                $this->metric('Low Balance', $rows->filter(fn ($row) => (float) $row['cells'][3] < 2)->count(), 'red', 'x'),
            ],
            'CTO Balance by Division',
            $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned')),
            ['Employee', 'CTO Earned', 'CTO Used', 'Remaining Balance'],
            $rows->all(),
            $employees,
            [
                $this->chart('CTO by Division', 'bar', $this->bars($employees->countBy(fn (Employee $employee) => $employee->division ?: 'Unassigned'))),
                $this->chart('CTO Earned vs Used', 'doughnut', [
                    ['label' => 'Earned', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][1]), 'color' => '#10b981'],
                    ['label' => 'Used', 'value' => $rows->sum(fn ($row) => (float) $row['cells'][2]), 'color' => '#f59e0b'],
                ]),
                $this->chart('Credits Remaining', 'bar', $rows->map(fn ($row) => ['label' => $this->abbreviateLabel($row['cells'][0]), 'fullLabel' => $row['cells'][0], 'value' => (float) $row['cells'][3]])->all()),
            ]
        );
    }

    private function reportPayload(string $title, array $metrics, string $chartTitle, array $bars, array $columns, array $rows, Collection $employees, ?array $charts = null): array
    {
        return [
            'title' => $title,
            'icon' => 'M9 17v-6m4 6V7m4 10v-4',
            'gender' => $this->genderBreakdown($employees),
            'employment' => $this->employmentBreakdown($employees),
            'metrics' => $metrics,
            'chartTwoTitle' => $chartTitle,
            'bars' => $bars,
            'charts' => $charts ?? [
                $this->chart($chartTitle, 'bar', $bars),
                $this->chart('Gender Distribution', 'doughnut', [
                    ['label' => 'Male', 'value' => $this->genderBreakdown($employees)['male'], 'color' => '#0038a8'],
                    ['label' => 'Female', 'value' => $this->genderBreakdown($employees)['female'], 'color' => '#ec4899'],
                ]),
                $this->chart('Employment Status', 'doughnut', collect($this->employmentBreakdown($employees)['items'])->all()),
            ],
            'recordCount' => count($rows),
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    private function metric(string $label, string|int|float $value, string $color, string $icon): array
    {
        $colors = [
            'blue' => ['badge' => 'bg-blue-50 text-blue-700', 'text' => 'text-[#0038a8]'],
            'green' => ['badge' => 'bg-emerald-50 text-emerald-700', 'text' => 'text-emerald-700'],
            'amber' => ['badge' => 'bg-amber-50 text-amber-700', 'text' => 'text-amber-600'],
            'red' => ['badge' => 'bg-red-50 text-red-700', 'text' => 'text-red-600'],
        ];

        $icons = [
            'chart' => 'M9 17v-6m4 6V7m4 10v-4',
            'check' => 'M5 13l4 4L19 7',
            'clock' => 'M12 8v4l3 3',
            'x' => 'M6 18L18 6M6 6l12 12',
            'users' => 'M17 20h5v-2a4 4 0 00-4-4h-1M9 20H4v-2a4 4 0 014-4h1m4-4a4 4 0 11-8 0 4 4 0 018 0zm8 0a4 4 0 11-8 0 4 4 0 018 0z',
            'calendar' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        ];

        return [
            'label' => $label,
            'value' => (string) $value,
            'badge' => $colors[$color]['badge'] ?? $colors['blue']['badge'],
            'text' => $colors[$color]['text'] ?? $colors['blue']['text'],
            'icon' => $icons[$icon] ?? $icons['chart'],
        ];
    }

    private function chart(string $title, string $type, array|Collection $items): array
    {
        $colors = ['#0038a8', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'];

        return [
            'title' => $title,
            'type' => $type,
            'items' => collect($items)
                ->values()
                ->map(fn ($item, $index) => [
                    'label' => $item['label'] ?? 'N/A',
                    'fullLabel' => $item['fullLabel'] ?? ($item['label'] ?? 'N/A'),
                    'shortLabel' => $item['shortLabel'] ?? ($item['label'] ?? 'N/A'),
                    'value' => (float) ($item['value'] ?? 0),
                    'color' => $item['color'] ?? $colors[$index % count($colors)],
                ])
                ->all(),
        ];
    }

    private function row(array $cells, ?Employee $employee = null, ?string $date = null): array
    {
        return [
            'key' => md5(json_encode($cells).'-'.uniqid('', true)),
            'cells' => $cells,
            'division' => $employee?->division ?: '',
            'employmentStatus' => $this->displayEmploymentStatus($employee?->employment_status),
            'sex' => $employee?->pdsPersonal?->sex ?: '',
            'date' => $date,
        ];
    }

    private function bars(Collection $counts): array
    {
        $max = max((float) $counts->max(), 1);

        return $counts
            ->sortDesc()
            ->map(fn ($value, $label) => [
                'label' => $this->abbreviateLabel((string) $label),
                'fullLabel' => (string) $label,
                'value' => round((float) $value, 2),
                'percent' => max(6, round(((float) $value / $max) * 100)),
            ])
            ->values()
            ->all();
    }

    private function abbreviateLabel(string $label): string
    {
        $label = trim($label);

        if ($label === '') {
            return 'N/A';
        }

        $known = [
            'Migrant Workers Processing Division' => 'MWPD',
            'Finance and Administrative Division' => 'FAD',
            'Migrant Workers Protection Division' => 'MWPrD',
            'Welfare and Reintegration Services Division' => 'WRSD',
        ];

        foreach ($known as $name => $abbr) {
            if (strcasecmp($label, $name) === 0) {
                return $abbr;
            }
        }

        $words = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', ' ', $label));
        $initials = collect($words)
            ->filter(fn ($word) => strlen($word) > 0 && ! in_array(strtolower($word), ['and', 'of', 'the', 'for'], true))
            ->map(fn ($word) => strtoupper(substr($word, 0, 1)))
            ->take(5)
            ->implode('');

        return $initials !== '' ? $initials : $label;
    }

    private function genderBreakdown(Collection $employees): array
    {
        $male = $employees->filter(fn ($employee) => strtolower((string) $employee?->pdsPersonal?->sex) === 'male')->count();
        $female = $employees->filter(fn ($employee) => strtolower((string) $employee?->pdsPersonal?->sex) === 'female')->count();
        $total = max($employees->count(), 0);

        return [
            'total' => $total,
            'male' => $male,
            'female' => $female,
            'malePercent' => $total > 0 ? round(($male / $total) * 100) : 0,
        ];
    }

    private function employmentBreakdown(Collection $employees): array
    {
        $items = collect([
            ['label' => 'Regular', 'shortLabel' => 'REG.', 'value' => $employees->filter(fn ($employee) => $this->isRegularStatus($employee?->employment_status))->count(), 'color' => '#0038a8'],
            ['label' => 'Job Order', 'shortLabel' => 'J.O.', 'value' => $employees->filter(fn ($employee) => $this->sameStatus($employee?->employment_status, 'Job Order'))->count(), 'color' => '#f59e0b'],
            ['label' => 'Contract of Service', 'shortLabel' => 'C.O.S.', 'value' => $employees->filter(fn ($employee) => $this->sameStatus($employee?->employment_status, 'Contractual') || $this->sameStatus($employee?->employment_status, 'Contract of Service'))->count(), 'color' => '#10b981'],
        ]);
        $statusTotal = (int) $items->sum('value');
        $total = max($statusTotal, 1);

        return [
            'total' => $statusTotal,
            'items' => $items->map(fn ($item) => [
                ...$item,
                'percent' => round(($item['value'] / $total) * 100),
            ])->all(),
        ];
    }

    private function applyEmployeeFilters($query, string $division, string $employmentStatus): void
    {
        $query
            ->when($division !== 'All Divisions', fn ($employeeQuery) => $this->applyDivisionFilter($employeeQuery, $division))
            ->when($employmentStatus !== 'All Employment Status', fn ($employeeQuery) => $this->applyEmploymentStatusFilter($employeeQuery, $employmentStatus));
    }

    private function applyDivisionFilter($query, string $division): void
    {
        $query->whereRaw('TRIM(division) = ?', [$division]);
    }

    private function applyEmploymentStatusFilter($query, string $employmentStatus): void
    {
        if ($this->sameStatus($employmentStatus, 'Regular')) {
            $query->whereIn('employment_status', ['Regular', 'Permanent']);

            return;
        }

        if ($this->sameStatus($employmentStatus, 'Contractual') || $this->sameStatus($employmentStatus, 'Contract of Service')) {
            $query->whereIn('employment_status', ['Contractual', 'Contract of Service']);
            return;
        }
        $query->where('employment_status', $employmentStatus);
    }

    private function employeeName(?Employee $employee): string
    {
        if (! $employee) {
            return 'N/A';
        }

        return trim(($employee->firstname ?? '').' '.($employee->middlename ? $employee->middlename.' ' : '').($employee->lastname ?? '')) ?: 'N/A';
    }

    private function hoursWorked($timeIn, $timeOut): float
    {
        if (! $timeIn || ! $timeOut) {
            return 0.0;
        }

        $minutes = Carbon::parse($timeIn)->diffInMinutes(Carbon::parse($timeOut));

        if ($minutes > 240) {
            $minutes -= 60;
        }

        return round($minutes / 60, 2);
    }

    private function submissionStatus($submittedAt, Carbon $deadline): string
    {
        if (! $submittedAt) {
            return now()->greaterThan($deadline) ? 'Missing / Overdue' : 'Not Submitted';
        }

        return Carbon::parse($submittedAt)->lessThanOrEqualTo($deadline) ? 'On Time' : 'Late';
    }

    private function countCells(Collection $rows, int $index): array
    {
        return $rows
            ->countBy(fn ($row) => (string) ($row['cells'][$index] ?? 'N/A'))
            ->map(fn ($value, $label) => ['label' => $label, 'value' => $value])
            ->values()
            ->all();
    }

    private function lateMinutes(DtrRecord $record): int
    {
        return app(\App\Services\AttendanceCalculator::class)->lateMinutes($record);
    }

    private function undertimeMinutes(DtrRecord $record): int
    {
        return app(\App\Services\AttendanceCalculator::class)->undertimeMinutes($record);
    }

    private function locatorDurationHours(LocatorSlip $slip): float
    {
        if (! $slip->time_from || ! $slip->time_to) {
            return 0.0;
        }

        $start = Carbon::parse($slip->time_from);
        $end = Carbon::parse($slip->time_to);

        if ($end->lessThan($start)) {
            $end->addDay();
        }

        return round($start->diffInMinutes($end) / 60, 3);
    }

    private function creditBalance(Collection $credits, string $needle): float
    {
        return (float) $credits
            ->filter(fn (LeaveCredit $credit) => str_contains(strtolower($credit->leaveType?->name ?? ''), strtolower($needle)))
            ->sum('balance');
    }

    private function locatorType(?string $type): string
    {
        return match (strtolower((string) $type)) {
            'official_business', 'official business', 'ob' => 'Official Business',
            'pass_slip', 'pass slip' => 'Pass Slip',
            default => $type ? ucwords(str_replace('_', ' ', $type)) : 'N/A',
        };
    }

    private function locatorTypeChart(Collection $slips): array
    {
        return $slips
            ->countBy(fn (LocatorSlip $slip) => $this->locatorType($slip->type))
            ->map(fn ($value, $label) => [
                'label' => (string) $label,
                'value' => (float) $value,
            ])
            ->values()
            ->all();
    }

    private function sameStatus(?string $actual, string $expected): bool
    {
        return strtolower(trim((string) $actual)) === strtolower($expected);
    }

    private function isRegularStatus(?string $status): bool
    {
        return $this->sameStatus($status, 'Regular') || $this->sameStatus($status, 'Permanent');
    }

    private function displayEmploymentStatus(?string $status): string
    {
        if (! $status) {
            return 'N/A';
        }

        if ($this->isRegularStatus($status)) {
            return 'Regular';
        }

        return $this->sameStatus($status, 'Contractual') ? 'Contract of Service' : $status;
    }

    private function databaseEmploymentStatus(string $status): string
    {
        if ($this->sameStatus($status, 'Regular')) {
            return 'Regular';
        }

        return $this->sameStatus($status, 'Contract of Service') ? 'Contractual' : $status;
    }

    private function validDate($value, string $fallback): string
    {
        if (blank($value)) return $fallback;
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function formatDate($value): string
    {
        try {
            return Carbon::parse($value)->format('M d, Y');
        } catch (\Throwable) {
            return 'N/A';
        }
    }

    private function dateKey($value): ?string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
