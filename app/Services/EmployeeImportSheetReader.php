<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

class EmployeeImportSheetReader
{
    public const MAX_ROWS = 1000;

    public const MAX_COLUMNS = 50;

    public const LABELS = [
        'firstname' => 'First Name', 'lastname' => 'Last Name', 'middlename' => 'Middle Name',
        'contact_number' => 'Contact Number', 'notification_email' => 'Personal Email',
        'division' => 'Division', 'position' => 'Position', 'employment_status' => 'Employment Status',
        'service_start_date' => 'Service Start Date', 'rfid_number' => 'RFID Number',
        'salary_grade' => 'Salary Grade', 'salary_step' => 'Step', 'salary_schedule_year' => 'Salary Year', 'monthly_salary' => 'Salary (₱)',
        'hris_username' => 'HRIS Username',
    ];

    public function read(string $path, string $extension): array
    {
        if (strtolower($extension) === 'pdf') {
            return app(EmployeeImportPdfReader::class)->read($path);
        }
        if (strtolower($extension) !== 'xlsx') {
            return ['Employee List' => $this->csv($path)];
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail('This file is not a readable XLSX workbook.');
        }
        try {
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $size += $zip->statIndex($i)['size'];
            }
            if ($zip->numFiles > 5000 || $size > 30 * 1024 * 1024) {
                $this->fail('This workbook is too large. Upload a smaller employee list.');
            }
        } finally {
            $zip->close();
        }
        try {
            $reader = new Xlsx;
            $info = $reader->listWorksheetInfo($path);
            if (count($info) > 10) {
                $this->fail('Upload a workbook with no more than 10 sheets.');
            }
            foreach ($info as $sheet) {
                if ($sheet['totalRows'] > self::MAX_ROWS || $sheet['totalColumns'] > self::MAX_COLUMNS) {
                    $this->fail('Each sheet can contain up to 1,000 rows and 50 columns. Remove unused rows or columns first.');
                }
            }
            $reader->setReadDataOnly(false);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= EmployeeImportSheetReader::MAX_ROWS
                        && Coordinate::columnIndexFromString($columnAddress) <= EmployeeImportSheetReader::MAX_COLUMNS;
                }
            });
            $book = $reader->load($path);
            try {
                $sheets = [];
                $total = 0;
                foreach ($book->getWorksheetIterator() as $sheet) {
                    if ($sheet->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE) {
                        continue;
                    }
                    $grid = [];
                    foreach ($sheet->getRowIterator() as $row) {
                        $values = [];
                        foreach ($row->getCellIterator() as $cell) {
                            $value = $cell->getValue();
                            if ($value === null) {
                                $values[] = '';

                                continue;
                            }
                            // Never evaluate uploaded formulas or external workbook references.
                            if ($cell->isFormula()) {
                                $value = (string) $value;
                            } elseif (is_numeric($value) && Date::isDateTime($cell)) {
                                $value = Date::excelToDateTimeObject((float) $value, 'UTC', $book->getExcelCalendar())->format('Y-m-d');
                            } else {
                                $value = $cell->getFormattedValue();
                            }
                            $values[] = trim((string) $value);
                        }
                        $this->validateCells($values);
                        if ($this->filled($values)) {
                            $grid[$row->getRowIndex()] = $values;
                            if (++$total > 2000) {
                                $this->fail('Upload no more than 2,000 populated rows across all sheets.');
                            }
                        }
                    }
                    if ($grid) {
                        $sheets[$sheet->getTitle()] = $grid;
                    }
                }
                if (! $sheets) {
                    $this->fail('The workbook has no populated rows.');
                }

                return $sheets;
            } finally {
                $book->disconnectWorksheets();
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->fail('The XLSX file could not be read. Save it as a normal, unencrypted Excel workbook and try again.');
        }
    }

    private function csv(string $path): array
    {
        $handle = fopen($path, 'rb');
        try {
            $grid = [];
            $line = 0;
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line++;
                if ($line > self::MAX_ROWS || count($cells) > self::MAX_COLUMNS) {
                    $this->fail('Upload a list with no more than 1,000 rows and 50 columns.');
                }
                $cells = array_map(fn ($value) => trim((string) $value), $cells);
                if ($line === 1) {
                    $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]);
                }
                $this->validateCells($cells);
                if ($this->filled($cells)) {
                    $grid[$line] = $cells;
                }
            }
            if (! $grid) {
                $this->fail('The file has no populated rows.');
            }

            return $grid;
        } finally {
            fclose($handle);
        }
    }

    private function validateCells(array $cells): void
    {
        foreach ($cells as $value) {
            if (! mb_check_encoding($value, 'UTF-8')) {
                $this->fail('Save the file as UTF-8 or XLSX, then upload it again.');
            }
            if (mb_strlen($value) > 1000) {
                $this->fail('An imported cell contains more than 1,000 characters. Shorten it before uploading.');
            }
        }
    }

    private function filled(array $cells): bool
    {
        return count(array_filter($cells, fn ($value) => $value !== '')) > 0;
    }

    public function field(string $heading): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($heading));
        $aliases = [
            'firstname' => ['firstname', 'givenname', 'givenames', 'givennamefirst'],
            'lastname' => ['lastname', 'surname', 'familyname'],
            'middlename' => ['middlename', 'middleinitial'],
            'notification_email' => ['notificationemail', 'personalemail', 'email', 'emailaddress', 'recoveryemail', 'personalemailaddress'],
            'contact_number' => ['contactnumber', 'contactno', 'mobilenumber', 'mobileno', 'phone', 'phonenumber', 'cellphonenumber'],
            'division' => ['division', 'divisionoffice', 'office'],
            'position' => ['position', 'positiontitle', 'designation', 'jobtitle'],
            'employment_status' => ['employmentstatus', 'appointmentstatus', 'statusofappointment'],
            'service_start_date' => ['servicestartdate', 'datehired', 'hiredate', 'startdate', 'dateofappointment'],
            'hris_username' => ['hrisusername', 'username'],
            'rfid_number' => ['rfidnumber', 'rfid', 'cardnumber', 'cardno'],
            'salary_grade' => ['salarygrade', 'sg', 'grade'],
            'salary_step' => ['salarystep', 'step', 'stepincrement'],
            'salary_schedule_year' => ['salaryscheduleyear', 'salaryyear', 'scheduleyear'],
            'monthly_salary' => ['monthlysalary', 'salary', 'basicsalary', 'salaryphp'],
        ];
        foreach ($aliases as $field => $names) {
            if (in_array($key, $names, true)) {
                return $field;
            }
        }

        return null;
    }

    public function headerRow(array $grid): int
    {
        $best = array_key_first($grid);
        $score = -1;
        foreach (array_slice($grid, 0, 30, true) as $number => $cells) {
            $matches = array_unique(array_filter(array_map(fn ($value) => $this->field($value), $cells)));
            if (count($matches) > $score) {
                $best = $number;
                $score = count($matches);
            }
        }

        return $best;
    }

    public function mapping(array $headings): array
    {
        $mapping = array_fill_keys(array_keys(self::LABELS), '');
        foreach ($headings as $column => $heading) {
            $field = $this->field($heading);
            if ($field && $mapping[$field] === '') {
                $mapping[$field] = (string) $column;
            }
        }

        return $mapping;
    }

    public function rows(array $grid, int $header, array $mapping): array
    {
        $rows = [];
        foreach ($grid as $line => $cells) {
            if ($line <= $header) {
                continue;
            }
            $data = [];
            foreach (array_keys(self::LABELS) as $field) {
                $column = $mapping[$field] ?? '';
                $data[$field] = $column !== '' ? trim((string) ($cells[(int) $column] ?? '')) : '';
            }
            if (! $this->filled(array_values($data))) {
                continue;
            }
            if (count($rows) >= BulkEmployeeImportService::LIMIT) {
                $this->fail('Import up to 200 employees per batch. Use a smaller employee list.');
            }
            $rows[] = ['line' => $line, 'data' => $data];
        }
        if (! $rows) {
            $this->fail('No employee rows were found below the selected heading row. Check your sheet and column mapping.');
        }

        return $rows;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
