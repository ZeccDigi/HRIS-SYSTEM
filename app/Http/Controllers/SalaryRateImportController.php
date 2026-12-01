<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Models\SalaryRate;
use App\Models\UtilityOption;
use App\Services\SalaryRateImportService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalaryRateImportController extends Controller
{
    private function key(Request $request): string
    {
        return 'salary_import.'.$request->user()->id;
    }

    public function preview(Request $request, SalaryRateImportService $service)
    {
        $request->validate(['salary_file' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:20480'],
            'import_year' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 10)]]);
        $file = $request->file('salary_file');
        $rows = $service->read($file->getRealPath(), strtolower($file->getClientOriginalExtension()), $request->integer('import_year'));
        $request->session()->put($this->key($request), ['token' => (string) Str::uuid(), 'filename' => $file->getClientOriginalName(), 'rows' => $service->inspect($rows)]);

        return redirect()->route('utilities.salary-rates.import.show');
    }

    public function show(Request $request)
    {
        $draft = $request->session()->get($this->key($request));
        if (! $draft) {
            return redirect()->route('utilities.index', ['tab' => 'salary-schedule']);
        }
        $grades = UtilityOption::listFor('salary_grades');
        $steps = UtilityOption::listFor('step_increments');
        $hasErrors = collect($draft['rows'])->contains(fn ($row) => count($row['errors']) > 0);

        return response()->view('utilities.salary-import', compact('draft', 'grades', 'steps', 'hasErrors'))->header('Cache-Control', 'no-store');
    }

    public function review(Request $request, SalaryRateImportService $service)
    {
        $data = $request->validate(['token' => ['required', 'uuid'], 'rows_payload' => ['required', 'string', 'max:1000000'], 'intent' => ['required', 'in:check,save']]);
        $draft = $request->session()->get($this->key($request));
        abort_unless($draft && hash_equals($draft['token'], $data['token']), 409, 'This preview was replaced or cancelled. Upload the file again.');
        try {
            $input = json_decode($data['rows_payload'], true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['rows_payload' => 'The preview could not be read. Upload the file again.']);
        }
        if (! is_array($input) || ! array_is_list($input) || ! $input || count($input) > 2000 || collect($input)->contains(fn ($row) => ! is_array($row))) {
            throw ValidationException::withMessages(['rows_payload' => 'Keep between 1 and 2,000 rows in the preview.']);
        }
        $rows = $service->inspect($input);
        $draft['rows'] = $rows;
        $request->session()->put($this->key($request), $draft);
        if ($data['intent'] !== 'save' || collect($rows)->contains(fn ($row) => count($row['errors']) > 0)) {
            return redirect()->route('utilities.salary-rates.import.show')->with('success', collect($rows)->contains(fn ($row) => count($row['errors']) > 0) ? 'Correct the highlighted rows, then check again.' : 'All rows checked. Ready to save.');
        }
        try {
            DB::transaction(function () use ($rows, $request) {
                foreach ($rows as $row) {
                    $exists = SalaryRate::withTrashed()->where('year', $row['year'])->where('salary_grade', $row['salary_grade'])->where('salary_step', $row['salary_step'])->lockForUpdate()->exists();
                    if ($exists) {
                        throw ValidationException::withMessages(['salary_import' => 'A salary rate was added after this preview. Check the records again. Nothing was imported.']);
                    }
                    SalaryRate::create([...array_intersect_key($row, array_flip(['year', 'salary_grade', 'salary_step', 'monthly_salary'])), 'is_active' => true]);
                }
                AuditLogListener::logActivity('Import Salary Rates', 'Utilities', count($rows).' salary rates imported after preview.', $request->user());
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['salary_import' => 'A salary rate was added after this preview. Check the records again. Nothing was imported.']);
        }
        $request->session()->forget($this->key($request));

        return redirect()->route('utilities.index', ['tab' => 'salary-schedule'])->with('success', count($rows).' salary rates imported.');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget($this->key($request));

        return redirect()->route('utilities.index', ['tab' => 'salary-schedule']);
    }
}
