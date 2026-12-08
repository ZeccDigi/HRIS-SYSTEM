<?php

namespace App\Http\Controllers;

use App\Models\CoreTimeRequest;
use App\Services\CoreTimeRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CoreTimeRequestController extends Controller
{
    public function index(Request $request)
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403);
        $pending = CoreTimeRequest::where('employee_id', $employee->id)->where('status', 'pending')->first();
        $defaultSchedule = $employee->core_time_schedule ?: array_fill_keys(
            ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            ['am_start' => '08:00', 'am_end' => '12:00', 'pm_start' => '13:00', 'pm_end' => '17:00']
        );
        $createDefaults = [
            'core_time_start_date' => now('Asia/Manila')->toDateString(),
            'core_time_end_date' => max(now('Asia/Manila')->endOfMonth()->toDateString(), $employee->core_time_end_date?->toDateString() ?? ''),
            'core_time_schedule' => $defaultSchedule,
            'reason' => '',
        ];
        $editDefaults = $pending ? [
            'core_time_start_date' => $pending->core_time_start_date?->format('Y-m-d') ?? '',
            'core_time_end_date' => $pending->core_time_end_date?->format('Y-m-d') ?? '',
            'core_time_schedule' => $pending->core_time_schedule ?? [],
            'reason' => $pending->reason ?? '',
        ] : null;
        $openEdit = $pending && ($request->filled('edit') || old('_method') === 'PUT');
        $formEmployee = clone $employee;
        $formEmployee->forceFill($openEdit ? $pending->only(['core_time_start_date', 'core_time_end_date', 'core_time_schedule']) : [
            'core_time_start_date' => $createDefaults['core_time_start_date'],
            'core_time_end_date' => $createDefaults['core_time_end_date'],
            'core_time_schedule' => $createDefaults['core_time_schedule'],
        ]);
        $tab = $request->query('tab') === 'designation' ? 'designation' : 'requests';
        $year = $request->integer('year', now('Asia/Manila')->year);
        abort_unless($year >= 1900 && $year <= 9999, 422);
        $month = (string) $request->query('month', '');
        $monthInt = ctype_digit($month) ? (int) $month : 0;
        if ($monthInt < 1 || $monthInt > 12) {
            $month = '';
            $monthInt = 0;
        }
        $status = (string) $request->query('status', '');
        if (! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = '';
        }
        $search = trim((string) $request->query('search', ''));
        $ownRequests = CoreTimeRequest::where('employee_id', $employee->id);
        $earliest = (clone $ownRequests)->min('created_at');
        $firstYear = min($year, now('Asia/Manila')->year - 4, $earliest ? (int) substr($earliest, 0, 4) : $year);
        $yearOptions = range(max($year, now('Asia/Manila')->year), $firstYear);
        $designation = (clone $ownRequests)->where('status', 'approved')->orderByDesc('schedule_id')->orderByDesc('reviewed_at')->orderByDesc('id')->first();
        $requests = (clone $ownRequests)->with('reviewer')->whereYear('created_at', $year)
            ->when($monthInt > 0, fn ($query) => $query->whereMonth('created_at', $monthInt))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('status', 'like', '%'.$search.'%')
                ->orWhere('core_time_start_date', 'like', '%'.$search.'%')->orWhere('core_time_end_date', 'like', '%'.$search.'%')))
            ->latest()->paginate(10)->withQueryString();
        return view('core-time.index', compact('employee', 'formEmployee', 'pending', 'createDefaults', 'editDefaults', 'openEdit', 'requests', 'designation', 'tab', 'year', 'yearOptions', 'month', 'status', 'search'));
    }

    public function store(Request $request, CoreTimeRequestService $service)
    {
        $record = $service->submit($request->user()->employee, $request->user(), $service->validate($request));
        return redirect()->route('core-time.show', $record)->with('success', 'Core-time request submitted for HR approval.');
    }

    public function update(Request $request, CoreTimeRequest $coreTimeRequest, CoreTimeRequestService $service)
    {
        abort_unless($coreTimeRequest->employee_id === $request->user()->employee?->id && $coreTimeRequest->submitted_by === $request->user()->id, 403);
        $service->submit($request->user()->employee, $request->user(), $service->validate($request), $coreTimeRequest);
        return redirect()->route('core-time.show', $coreTimeRequest)->with('success', 'Pending core-time request updated.');
    }

    public function show(Request $request, CoreTimeRequest $coreTimeRequest)
    {
        abort_unless($coreTimeRequest->employee_id === $request->user()->employee?->id && $coreTimeRequest->submitted_by === $request->user()->id, 403);
        return $this->details($coreTimeRequest, false);
    }

    public function manageIndex(Request $request)
    {
        $status = $request->query('status', 'pending');
        $status = in_array($status, ['pending', 'all'], true) ? $status : 'pending';
        $filterStatus = (string) $request->query('filter_status', '');
        if (! in_array($filterStatus, ['pending', 'approved', 'rejected'], true)) {
            $filterStatus = '';
        }
        $month = (string) $request->query('month', '');
        $monthInt = ctype_digit($month) ? (int) $month : 0;
        if ($monthInt < 1 || $monthInt > 12) {
            $month = '';
            $monthInt = 0;
        }
        $search = trim((string) $request->query('search', ''));
        $year = $request->integer('year', now('Asia/Manila')->year);
        abort_unless($year >= 1900 && $year <= 9999, 422);
        $years = CoreTimeRequest::selectRaw('MIN(created_at) as earliest')->value('earliest');
        $firstYear = $years ? min((int) substr($years, 0, 4), now('Asia/Manila')->year - 2, $year) : min(now('Asia/Manila')->year - 2, $year);
        $yearOptions = range(max(now('Asia/Manila')->year, $year), $firstYear);
        $perPage = (int) $request->query('per_page', 5);
        $perPage = in_array($perPage, [5, 10, 20, 50], true) ? $perPage : 5;
        $requests = CoreTimeRequest::with('employee', 'reviewer', 'schedule')
            ->whereYear('created_at', $year)
            ->when($filterStatus !== '', fn ($query) => $query->where('status', $filterStatus), fn ($query) => $query->when($status !== 'all', fn ($q) => $q->where('status', $status)))
            ->when($monthInt > 0, fn ($query) => $query->whereMonth('created_at', $monthInt))
            ->when($search !== '', fn ($query) => $query->whereHas('employee', fn ($employees) =>
                $employees->where(fn ($names) => $names->where('firstname', 'like', '%'.$search.'%')
                    ->orWhere('lastname', 'like', '%'.$search.'%')->orWhere('division', 'like', '%'.$search.'%'))))
            ->latest()->paginate($perPage)->withQueryString();
        return view('core-time.manage', compact('requests', 'status', 'filterStatus', 'month', 'search', 'year', 'yearOptions', 'perPage'));
    }

    public function manageShow(CoreTimeRequest $coreTimeRequest)
    {
        return $this->details($coreTimeRequest, true);
    }

    private function details(CoreTimeRequest $record, bool $canReview)
    {
        $record->load('employee', 'reviewer', 'schedule');
        return view('core-time.show', ['record' => $record, 'canReview' => $canReview]);
    }

    public function review(Request $request, CoreTimeRequest $coreTimeRequest, CoreTimeRequestService $service)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'remarks' => ['nullable', 'required_if:status,rejected', 'string', 'max:2000'],
        ]);
        $service->review($coreTimeRequest, $request->user(), $data['status'], $data['remarks'] ?? null);
        if ($request->boolean('from_employee')) {
            return redirect()->route('employees.show', ['employee' => $coreTimeRequest->employee_id, 'tab' => 'core-time', 'core_time_request' => $coreTimeRequest->id])->with('success', 'Core-time request '.$data['status'].'.');
        }
        if ($request->boolean('from_manage')) {
            return redirect()->route('hr.core-time.index', ['status' => $request->input('return_status', 'pending')])->with('success', 'Core-time request '.$data['status'].'.');
        }
        return redirect()->route('hr.core-time.show', $coreTimeRequest)->with('success', 'Core-time request '.$data['status'].'.');
    }
}
