<?php

namespace App\Http\Controllers;

use App\Listeners\AuditLogListener;
use App\Services\BulkEmployeeImportService;
use App\Services\EmployeeImportDraftStore;
use App\Services\EmployeeImportSheetReader;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class BulkEmployeeImportController extends Controller
{
    private function page(array $data = [])
    {
        return response()->view('employees.bulk-import', ['currentFilename' => '', ...$data])
            ->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, BulkEmployeeImportService $service, EmployeeImportSheetReader $reader)
    {
        $drafts = app(EmployeeImportDraftStore::class);
        // Upload previews are intentionally temporary. A fresh page load starts a
        // new list, so an old file or editable table cannot be mistaken for a new one.
        $drafts->clear($request->user()->id);
        return $this->page(['divisions' => $service->divisions()]);
    }

    public function template(Request $request, BulkEmployeeImportService $service)
    {
        return response()->streamDownload(function () use ($service) {
            $book = new Spreadsheet;
            try {
                $sheet = $book->getActiveSheet()->setTitle('Employees');
                $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
                $sheet->getStyle('A1:O1')->getFont()->setBold(true);
                $sheet->getStyle('D2:E201')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->getStyle('J2:J201')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->getStyle('O2:O201')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                $sheet->getStyle('I2:I201')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                $options = $book->createSheet()->setTitle('DivisionOptions');
                $divisions = $service->divisions();
                foreach ($divisions as $index => $division) {
                    $options->setCellValueExplicit('A'.($index + 1), $division, DataType::TYPE_STRING);
                }
                if ($divisions) {
                    $book->addNamedRange(new NamedRange('EmployeeDivisions', $options, '$A$1:$A$'.count($divisions)));
                    $validation = new DataValidation;
                    $validation->setType(DataValidation::TYPE_LIST)
                        ->setErrorStyle(DataValidation::STYLE_STOP)
                        ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                        ->setErrorTitle('Choose a division')->setError('Select a division from the dropdown.')
                        ->setFormula1('=EmployeeDivisions');
                    $sheet->setDataValidation('F2:F201', $validation);
                }
                $statuses = ['Regular', 'Job Order', 'Contract of Service'];
                foreach ($statuses as $index => $status) {
                    $options->setCellValueExplicit('B'.($index + 1), $status, DataType::TYPE_STRING);
                }
                $book->addNamedRange(new NamedRange('EmployeeStatuses', $options, '$B$1:$B$'.count($statuses)));
                $statusValidation = new DataValidation;
                $statusValidation->setType(DataValidation::TYPE_LIST)
                    ->setErrorStyle(DataValidation::STYLE_STOP)
                    ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                    ->setErrorTitle('Choose an employment status')->setError('Select an employment status from the dropdown.')
                    ->setFormula1('=EmployeeStatuses');
                $sheet->setDataValidation('H2:H201', $statusValidation);
                $options->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:O201');
                foreach (range('A', 'O') as $column) {
                    $sheet->getColumnDimension($column)->setWidth(24);
                }
                $instructions = $book->createSheet()->setTitle('Instructions');
                $instructions->fromArray([
                    ['Fill one employee per row on the Employees sheet. Up to 200 employees per import.'],
                    ['Personal Email is the employee’s own email used for recovery and OTP.'],
                    ['Missing fields can be filled in the HRIS table after upload.'],
                    ['Middle Name, RFID, and Salary fields are optional. Blank usernames receive editable suggestions.'],
                    ['Excel dates and common written dates are accepted. Choose date order for ambiguous numeric dates.'],
                    ['Contact Number and RFID should be Text to preserve leading zeroes.'],
                    ['Check records before creating accounts. Login details are emailed to each Personal Email after account creation.'],
                ]);
                $instructions->getColumnDimension('A')->setWidth(110);
                $book->setActiveSheetIndex(0);
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'employee-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }

    public function preview(Request $request, BulkEmployeeImportService $service, EmployeeImportSheetReader $reader)
    {
        app(EmployeeImportDraftStore::class)->clear($request->user()->id);
        try {
            $maxFileKb = strtolower($request->file('file')?->getClientOriginalExtension() ?? '') === 'pdf' ? 20480 : 5120;
            $request->validate(['file' => 'required|file|max:'.$maxFileKb.'|extensions:pdf,xlsx']);
            $sheets = $reader->read($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
            if (strlen(json_encode($sheets, JSON_THROW_ON_ERROR)) > 2 * 1024 * 1024) {
                throw ValidationException::withMessages(['file' => 'The employee list contains too much data. Upload a smaller workbook or remove unused columns.']);
            }
            $sheet = array_key_first($sheets);
            $header = $reader->headerRow($sheets[$sheet]);
            $source = [
                'sheets' => $sheets, 'sheet' => $sheet, 'header' => $header,
                'kind' => strtolower($request->file('file')->getClientOriginalExtension()),
                'token' => (string) Str::uuid(), 'user_id' => $request->user()->id,
                'filename' => $request->file('file')->getClientOriginalName(), 'date_order' => 'auto',
            ];
            app(EmployeeImportDraftStore::class)->put($request->user()->id, 'bulk_employee_source', $source);
            $headings = $sheets[$sheet][$header];
            // The standard template opens directly; custom layouts get a mapping step.
            if ($source['kind'] !== 'pdf' && $header === 1 && count(array_filter($headings, fn ($value) => $value !== '')) >= 8
                && count(array_filter($headings, fn ($value) => $value !== '' && ! $reader->field($value))) === 0) {
                return $this->stage($request, $service, $reader->rows($sheets[$sheet], $header, $reader->mapping($headings)), 'auto', $source['filename']);
            }

            return $this->mappingPage($service, $reader, $source);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('employees.bulk.index'));
        }

    }

    private function mappingPage(BulkEmployeeImportService $service, EmployeeImportSheetReader $reader, array $source, ?string $notice = null)
    {
        return $this->page([
            'divisions' => $service->divisions(), 'source' => $source,
            'currentFilename' => $source['filename'] ?? '',
            'needsDateOrder' => collect($source['sheets'][$source['sheet']])->flatten()->contains(fn ($value) => $service->hasAmbiguousDate((string) $value)),
            'mapping' => $source['mapping'] ?? $reader->mapping($source['sheets'][$source['sheet']][$source['header']]),
            'notice' => $notice ?? (($source['kind'] ?? '') === 'pdf' ? 'PDF extraction is a draft. Review column mapping and every employee row. Use Remove for footers and other non-employee rows in the editable table.' : null),
        ]);
    }

    public function map(Request $request, BulkEmployeeImportService $service, EmployeeImportSheetReader $reader)
    {
        $request->validate([
            'source_token' => 'required|uuid', 'sheet' => 'required|string|max:255',
            'header' => 'required|integer|min:1|max:1000',
            'date_order' => ['required', Rule::in(['auto', 'dmy', 'mdy'])],
            'mapping' => 'sometimes|array', 'mapping.*' => 'nullable|integer|min:0|max:49',
        ]);
        $source = app(EmployeeImportDraftStore::class)->get($request->user()->id, 'bulk_employee_source');
        if (! $source || $source['user_id'] !== $request->user()->id
            || ! hash_equals($source['token'], (string) $request->input('source_token'))) {
            throw ValidationException::withMessages(['file' => 'This upload was replaced or completed. Open the current employee list.']);
        }
        $sheet = $request->string('sheet')->toString();
        $header = $request->integer('header');
        if (! isset($source['sheets'][$sheet][$header])) {
            return $this->mappingPage($service, $reader, $source, 'Choose a populated row in the selected sheet as the heading row.');
        }
        $source['sheet'] = $sheet;
        $source['header'] = $header;
        $source['date_order'] = $request->string('date_order')->toString();
        app(EmployeeImportDraftStore::class)->put($request->user()->id, 'bulk_employee_source', $source);
        if ($request->input('mode') === 'headers') {
            unset($source['mapping']);

            return $this->mappingPage($service, $reader, $source);
        }
        $mapping = array_intersect_key($request->input('mapping', []), EmployeeImportSheetReader::LABELS);
        $assigned = array_filter($mapping, fn ($column) => $column !== null && $column !== '');
        if (! $assigned || count($assigned) !== count(array_unique($assigned))) {
            return $this->mappingPage($service, $reader, [...$source, 'mapping' => $mapping], 'Map at least one column. Use each source column only once. Leave missing fields as Fill in table.');
        }
        try {
            $rows = $reader->rows($source['sheets'][$sheet], $header, $mapping);
        } catch (ValidationException $exception) {
            return $this->mappingPage($service, $reader, [...$source, 'mapping' => $mapping], implode(' ', $exception->validator->errors()->all()));
        }

        return $this->stage($request, $service, $rows, $source['date_order'], $source['filename'] ?? '');
    }

    private function stage(Request $request, BulkEmployeeImportService $service, array $rows, string $dateOrder, string $filename = '')
    {
        return $this->reviewPage($request, $service, [
            'rows' => $rows, 'date_order' => $dateOrder,
            'filename' => $filename,
            'user_id' => $request->user()->id,
        ]);
    }

    private function batch(Request $request, BulkEmployeeImportService $service): array
    {
        $request->validate([
            'token' => 'required|uuid', 'usernames' => 'sometimes|array|max:200', 'usernames.*' => 'nullable|string|max:64',
            'edits' => 'sometimes|nullable|string|max:2000000',
            'omit' => 'sometimes|nullable|string|max:10000',
            'date_order' => ['sometimes', Rule::in(['auto', 'dmy', 'mdy'])],
        ]);
        $batch = app(EmployeeImportDraftStore::class)->get($request->user()->id, 'bulk_employee_import');
        if (! $batch || $batch['user_id'] !== $request->user()->id
            || ! hash_equals($batch['token'], $request->string('token')->toString())) {
            throw ValidationException::withMessages(['file' => 'This table was replaced or already imported. Open the current employee list.'])->redirectTo(route('employees.bulk.index'));
        }
        try {
            $edits = $request->filled('edits') ? json_decode($request->input('edits'), true, 16, JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException $exception) {
            throw ValidationException::withMessages(['edits' => 'The table could not be read. Please try checking the records again.']);
        }
        Validator::make(['rows' => $edits], [
            'rows' => 'array|max:200', 'rows.*' => 'array', 'rows.*.*' => 'nullable|max:1000',
        ])->validate();
        foreach ($batch['rows'] as &$row) {
            foreach (BulkEmployeeImportService::HEADERS as $field) {
                if (array_key_exists($field, $edits[$row['line']] ?? [])) {
                    $row['data'][$field] = trim((string) $edits[$row['line']][$field]);
                }
            }
            $usernames = $request->input('usernames', []);
            if (array_key_exists($row['line'], $usernames)) {
                $row['data']['hris_username'] = trim((string) $usernames[$row['line']]);
            }
        }
        unset($row);
        try {
            $omit = $request->filled('omit') ? json_decode($request->input('omit'), true, 8, JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException $exception) {
            throw ValidationException::withMessages(['omit' => 'The row selection could not be read.']);
        }
        Validator::make(['omit' => $omit], ['omit' => 'array|max:200', 'omit.*' => 'integer'])->validate();
        $kept = array_values(array_filter($batch['rows'], fn ($row) => ! in_array((string) $row['line'], array_map('strval', $omit), true)));
        if ($kept) {
            $batch['rows'] = $kept;
        } else {
            $batch['empty_selection'] = true;
        }
        $batch['date_order'] = $request->input('date_order', $batch['date_order'] ?? 'auto');
        $batch['rows'] = $service->normalizeRows($batch['rows'], $batch['date_order']);

        return $batch;
    }

    public function review(Request $request, BulkEmployeeImportService $service)
    {
        $batch = $this->batch($request, $service);

        if ($request->expectsJson()) {
            $notice = null;
            if (! empty($batch['empty_selection'])) {
                $notice = 'Keep at least one employee row. No accounts were created.';
                unset($batch['empty_selection']);
            }
            $batch['rows'] = $service->review($service->suggestUsernames($service->normalizeRows($batch['rows'], $batch['date_order'] ?? 'auto')));
            $batch['token'] = (string) Str::uuid();
            app(EmployeeImportDraftStore::class)->put($request->user()->id, 'bulk_employee_import', $batch);

            return response()->json([
                'success' => true,
                'token' => $batch['token'],
                'hasErrors' => collect($batch['rows'])->contains(fn ($row) => count($row['errors']) > 0),
                'edits' => collect($batch['rows'])->mapWithKeys(fn ($row) => [$row['line'] => $row['data']])->all(),
                'errors' => collect($batch['rows'])->mapWithKeys(fn ($row) => [
                    $row['line'] => collect($row['field_errors'] ?? [])->map(fn ($errs, $h) => array_map(fn ($e) => \App\Support\EmployeeImportFeedback::compact($e, $h), $errs))->all(),
                ])->all(),
                'notice' => $notice,
            ]);
        }

        return $this->reviewPage($request, $service, $batch);
    }

    private function reviewPage(Request $request, BulkEmployeeImportService $service, array $batch, ?string $notice = null)
    {
        if (! empty($batch['empty_selection'])) {
            $notice = 'Keep at least one employee row. No accounts were created.';
            unset($batch['empty_selection']);
        }
        $batch['rows'] = $service->review($service->suggestUsernames($service->normalizeRows($batch['rows'], $batch['date_order'] ?? 'auto')));
        $batch['token'] = (string) Str::uuid();
        app(EmployeeImportDraftStore::class)->put($request->user()->id, 'bulk_employee_import', $batch);

        $salaryRates = \App\Models\SalaryRate::where('is_active', true)->where('year', '<=', now()->year)->get(['salary_grade', 'salary_step', 'year', 'monthly_salary']);
        $salaryGrades = \App\Models\UtilityOption::listFor('salary_grades')->pluck('value')->all();
        $salarySteps = \App\Models\UtilityOption::listFor('step_increments')->pluck('value')->all();
        $salaryYears = collect(range((int) now()->year, 2000))->merge($salaryRates->pluck('year'))->unique()->sortDesc()->values()->all();

        return $this->page([
            'divisions' => $service->divisions(), 'rows' => $batch['rows'],
            'currentFilename' => $batch['filename'] ?? '',
            'hasErrors' => collect($batch['rows'])->contains(fn ($row) => count($row['errors']) > 0),
            'needsDateOrder' => collect($batch['rows'])->contains(fn ($row) => $service->hasAmbiguousDate((string) $row['data']['service_start_date'])),
            'token' => $batch['token'], 'dateOrder' => $batch['date_order'] ?? 'auto', 'notice' => $notice,
            'salaryRates' => $salaryRates, 'salaryGrades' => $salaryGrades, 'salarySteps' => $salarySteps, 'salaryYears' => $salaryYears,
        ]);
    }

    public function store(Request $request, BulkEmployeeImportService $service)
    {
        $batch = $this->batch($request, $service);
        if (! empty($batch['empty_selection'])) {
            return $this->reviewPage($request, $service, $batch);
        }
        $batch['rows'] = $service->review($service->suggestUsernames($batch['rows']));
        if (collect($batch['rows'])->contains(fn ($row) => count($row['errors']) > 0)) {
            return $this->reviewPage($request, $service, $batch);
        }
        try {
            $credentials = $service->create($batch['rows']);
        } catch (ValidationException $exception) {
            return $this->reviewPage($request, $service, $batch, 'The employee data changed while saving. No accounts were added. Check the highlighted records again.');
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            return $this->reviewPage($request, $service, $batch, 'Another account was created with matching details. Review the highlighted cells and check again.');
        }
        app(EmployeeImportDraftStore::class)->clear($request->user()->id);
        $credentials = app(\App\Services\AccountEmailDeliveryService::class)->sendBatch($credentials);
        AuditLogListener::logActivity('Bulk Create Employees', 'Employees', 'Created '.count($credentials).' employee accounts by bulk import.', $request->user());

        return $this->page(['divisions' => $service->divisions(), 'credentials' => $credentials]);
    }
}
