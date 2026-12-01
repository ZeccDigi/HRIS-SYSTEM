<?php

namespace App\Services;

use App\Models\SalaryRate;
use App\Models\UtilityOption;
use App\Support\UtilityOptionRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalaryRateImportService
{
    public function read(string $path, string $extension, int $year): array
    {
        $sheets = strtolower($extension) === 'pdf' ? app(SalaryRatePdfReader::class)->read($path) : app(EmployeeImportSheetReader::class)->read($path, $extension);
        $rows = [];
        foreach ($sheets as $sheet => $grid) {
            $header = null;
            foreach (array_slice($grid, 0, 30, true) as $number => $cells) {
                $columns = [];
                $steps = [];
                foreach ($cells as $index => $heading) {
                    $key = preg_replace('/[^a-z0-9]/', '', strtolower($heading));
                    $field = match ($key) {
                        'year', 'salaryyear', 'scheduleyear' => 'year',
                        'sg', 'grade', 'salarygrade' => 'salary_grade',
                        'step', 'salarystep', 'stepincrement' => 'salary_step',
                        'salary', 'amount', 'monthlysalary', 'monthlybasicsalary', 'monthlyrate' => 'monthly_salary',
                        default => null,
                    };
                    if ($field) {
                        $columns[$field] = $index;
                    }
                    if (preg_match('/^step([1-9][0-9]*)$/', $key, $match)) {
                        $steps[$index] = 'Step '.$match[1];
                    }
                }
                if (isset($columns['salary_grade']) && ($steps || isset($columns['salary_step'], $columns['monthly_salary']))) {
                    $header = ['number' => $number, 'columns' => $columns, 'steps' => $steps];
                    break;
                }
            }
            if (! $header) {
                continue;
            }
            foreach ($grid as $number => $cells) {
                if ($number <= $header['number']) {
                    continue;
                }
                $columns = $header['columns'];
                $base = ['year' => isset($columns['year']) ? ($cells[$columns['year']] ?? '') : $year,
                    'salary_grade' => $cells[$columns['salary_grade']] ?? '', 'source' => $sheet.' · row '.$number];
                if ($header['steps']) {
                    foreach ($header['steps'] as $column => $step) {
                        $amount = $cells[$column] ?? '';
                        if (trim((string) $amount) === '') {
                            continue;
                        }
                        $rows[] = [...$base, 'salary_step' => $step, 'monthly_salary' => $amount];
                    }
                } else {
                    $rows[] = [...$base, 'salary_step' => $cells[$columns['salary_step']] ?? '', 'monthly_salary' => $cells[$columns['monthly_salary']] ?? ''];
                }
                if (count($rows) > 2000) {
                    $this->fail('Upload no more than 2,000 salary rates at a time.');
                }
            }
        }
        if (! $rows) {
            $this->fail('No salary table found. Use Salary Grade and Step 1–8 columns, or Year, Salary Grade, Step and Monthly Salary columns.');
        }

        return $rows;
    }

    public function inspect(array $input): array
    {
        UtilityOptionRegistry::ensureDefaults();
        $grades = UtilityOption::listFor('salary_grades')->pluck('value')->all();
        $steps = UtilityOption::listFor('step_increments')->pluck('value')->all();
        $rows = [];
        $keys = [];
        $existing = SalaryRate::withTrashed()->get(['year', 'salary_grade', 'salary_step'])->keyBy(fn ($rate) => $rate->year.'|'.$rate->salary_grade.'|'.$rate->salary_step);
        foreach ($input as $index => $row) {
            foreach (['year', 'salary_grade', 'salary_step', 'monthly_salary', 'source'] as $field) {
                if (isset($row[$field]) && ! is_scalar($row[$field])) {
                    $row[$field] = '';
                }
            }
            $grade = trim((string) ($row['salary_grade'] ?? ''));
            $step = trim((string) ($row['salary_step'] ?? ''));
            if (preg_match('/^(?:salary\s*grade|sg)?\s*([0-9]+)$/i', $grade, $match)) {
                $grade = 'SG '.(int) $match[1];
            }
            if (preg_match('/^(?:step)?\s*([0-9]+)$/i', $step, $match)) {
                $step = 'Step '.(int) $match[1];
            }
            $amount = trim((string) ($row['monthly_salary'] ?? ''));
            $amount = trim(preg_replace('/^(?:₱|PHP|P)\s*/iu', '', $amount));
            if (preg_match('/^[0-9]{1,3}(?:,[0-9]{3})+(?:\.[0-9]{1,2})?$/', $amount)) {
                $amount = str_replace(',', '', $amount);
            }
            $data = ['year' => trim((string) ($row['year'] ?? '')), 'salary_grade' => $grade, 'salary_step' => $step, 'monthly_salary' => $amount];
            $validator = Validator::make($data, [
                'year' => ['bail', 'required', 'integer', 'min:2000', 'max:'.(now()->year + 10)],
                'salary_grade' => ['bail', 'required', Rule::in($grades)], 'salary_step' => ['bail', 'required', Rule::in($steps)],
                'monthly_salary' => ['bail', 'required', 'regex:/^[0-9]+(?:\.[0-9]{1,2})?$/', 'numeric', 'gt:0', 'max:99999999.99'],
            ], ['salary_grade.in' => 'Choose an active salary grade from Utilities.', 'salary_step.in' => 'Choose an active step from Utilities.', 'monthly_salary.regex' => 'Enter a positive amount with no more than two decimal places.']);
            $errors = $validator->errors()->all();
            $key = $data['year'].'|'.$grade.'|'.$step;
            if ($existing->has($key)) {
                $errors[] = 'This year, grade and step already exist (including archived rates). Remove this row or edit the existing rate.';
            }
            if (isset($keys[$key])) {
                $errors[] = 'Duplicate year, grade and step in this upload.';
                $rows[$keys[$key]]['errors'][] = 'Duplicate year, grade and step in this upload.';
            }
            $keys[$key] = $index;
            $rows[] = [...$data, 'source' => mb_substr((string) ($row['source'] ?? 'Row '.($index + 1)), 0, 120), 'errors' => array_values(array_unique($errors))];
        }

        return $rows;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['salary_file' => $message]);
    }
}
