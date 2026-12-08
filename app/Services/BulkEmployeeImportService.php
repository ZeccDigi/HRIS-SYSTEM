<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\SalaryRate;
use App\Models\User;
use App\Models\UtilityOption;
use App\Support\UtilityOptionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BulkEmployeeImportService
{
    public const HEADERS = [
        'firstname', 'lastname', 'middlename', 'contact_number', 'notification_email',
        'division', 'position', 'employment_status', 'service_start_date', 'rfid_number',
        'salary_grade', 'salary_step', 'salary_schedule_year', 'monthly_salary', 'hris_username',
    ];

    public const LIMIT = 200;

    public function divisions(): array
    {
        UtilityOptionRegistry::ensureDefaults();

        return UtilityOption::listFor('divisions')->pluck('value')->all();
    }

    public function read(string $path): array
    {
        $reader = app(EmployeeImportSheetReader::class);
        $grid = $reader->read($path, 'csv')['Employee List'];
        $header = $reader->headerRow($grid);

        return $reader->rows($grid, $header, $reader->mapping($grid[$header]));
    }

    public function hasAmbiguousDate(string $value): bool
    {
        if (! preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}$/', trim($value))) {
            return false;
        }
        $dmy = $this->normalizeDate($value, 'dmy');
        $mdy = $this->normalizeDate($value, 'mdy');

        return $dmy !== null && $mdy !== null && $dmy !== $mdy;
    }

    public function normalizeDate(string $value, string $order = 'auto'): ?string
    {
        $value = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $value)));
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $value, $parts)) {
            return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                ? sprintf('%04d-%02d-%02d', $parts[1], $parts[2], $parts[3]) : null;
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $value, $parts)) {
            $first = (int) $parts[1];
            $second = (int) $parts[2];
            $year = (int) $parts[3];
            $dmy = checkdate($second, $first, $year);
            $mdy = checkdate($first, $second, $year);
            if ($order === 'auto' && $dmy && $mdy && $first !== $second) {
                return null;
            }
            if ($order === 'dmy' || ($order === 'auto' && $dmy)) {
                return $dmy ? sprintf('%04d-%02d-%02d', $year, $second, $first) : null;
            }

            return $mdy ? sprintf('%04d-%02d-%02d', $year, $first, $second) : null;
        }
        foreach (['j M Y', 'j F Y', 'M j Y', 'F j Y', 'j-M-Y', 'j-F-Y', 'Y M j', 'Y F j'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || (! $errors['warning_count'] && ! $errors['error_count']))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    public function normalizeRows(array $rows, string $order = 'auto'): array
    {
        $rates = SalaryRate::where('is_active', true)
            ->where('year', '<=', now()->year)
            ->get()
            ->keyBy(fn (SalaryRate $r) => $r->salary_grade.'|'.$r->salary_step.'|'.$r->year);

        foreach ($rows as &$row) {
            foreach (self::HEADERS as $field) {
                $row['data'][$field] = trim((string) ($row['data'][$field] ?? ''));
            }
            foreach (['hris_username', 'notification_email'] as $field) {
                $row['data'][$field] = strtolower($row['data'][$field]);
            }
            $row['data']['service_start_date'] = $this->normalizeDate($row['data']['service_start_date'], $order) ?? $row['data']['service_start_date'];
            if ($row['data']['rfid_number'] === '') {
                $row['data']['rfid_number'] = null;
            }

            $sg = $row['data']['salary_grade'];
            if ($sg !== '' && ctype_digit($sg)) {
                $sg = 'SG '.$sg;
            } elseif ($sg !== '' && preg_match('/^sg\s*(\d+)$/i', $sg, $m)) {
                $sg = 'SG '.$m[1];
            }
            $row['data']['salary_grade'] = $sg !== '' ? $sg : null;

            $step = $row['data']['salary_step'];
            if ($step !== '' && ctype_digit($step)) {
                $step = 'Step '.$step;
            } elseif ($step !== '' && preg_match('/^step\s*(\d+)$/i', $step, $m)) {
                $step = 'Step '.$m[1];
            }
            $row['data']['salary_step'] = $step !== '' ? $step : null;

            $sYear = $row['data']['salary_schedule_year'];
            $row['data']['salary_schedule_year'] = $sYear !== '' ? (ctype_digit($sYear) ? (int) $sYear : $sYear) : ($row['data']['salary_grade'] ? (int) now()->year : null);

            $rawSalary = str_replace(['₱', ',', ' '], '', (string) $row['data']['monthly_salary']);
            $row['data']['monthly_salary'] = $rawSalary !== '' ? $rawSalary : null;

            if ($row['data']['salary_grade'] && $row['data']['salary_step'] && $row['data']['salary_schedule_year']) {
                $matchedRate = $rates->get($row['data']['salary_grade'].'|'.$row['data']['salary_step'].'|'.$row['data']['salary_schedule_year']);
                if ($matchedRate) {
                    $row['data']['monthly_salary'] = (string) $matchedRate->monthly_salary;
                }
            }
        }
        unset($row);

        return $rows;
    }

    public function suggestUsernames(array $rows): array
    {
        $reserved = [];
        foreach ($rows as $row) {
            $name = strtolower(trim((string) ($row['data']['hris_username'] ?? '')));
            if ($name !== '') {
                $reserved[$name] = true;
            }
        }
        foreach ($rows as &$row) {
            $row['data']['hris_username'] = strtolower(trim((string) ($row['data']['hris_username'] ?? '')));
            if ($row['data']['hris_username'] !== '') {
                continue;
            }
            $part = fn ($value) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($value)));
            $last = $part($row['data']['lastname']);
            $first = $part($row['data']['firstname']);
            $base = substr($last && $first ? $last.'.'.$first : ($last ?: $first ?: 'employee'), 0, 64);
            $candidate = $base;
            $suffix = 1;
            while (isset($reserved[$candidate]) || User::where('email', $candidate.'@dmw.gov.ph')->exists()) {
                $ending = (string) ++$suffix;
                $candidate = substr($base, 0, 64 - strlen($ending)).$ending;
            }
            $row['data']['hris_username'] = $candidate;
            $reserved[$candidate] = true;
        }
        unset($row);

        return $rows;
    }

    public function review(array $rows): array
    {
        $rows = $this->normalizeRows($rows);
        $divisions = $this->divisions();
        $groups = ['hris_username' => [], 'notification_email' => [], 'rfid_number' => []];
        foreach ($rows as $entry) {
            foreach (array_keys($groups) as $field) {
                $value = strtolower((string) ($entry['data'][$field] ?? ''));
                if ($value !== '') {
                    $groups[$field][$value][] = $entry['line'];
                }
            }
        }
        $salaryGrades = UtilityOption::listFor('salary_grades')->pluck('value')->all();
        $salarySteps = UtilityOption::listFor('step_increments')->pluck('value')->all();

        foreach ($rows as &$row) {
            $data = $row['data'];
            $validator = Validator::make($data, [
                'firstname' => 'required|string|max:255',
                'lastname' => 'required|string|max:255',
                'middlename' => 'nullable|string|max:255',
                'contact_number' => 'required|string|digits:11',
                'notification_email' => ['required', 'email', 'max:255', Rule::unique('employees', 'notification_email')],
                'division' => ['required', 'string', Rule::in($divisions)],
                'position' => 'required|string|max:255',
                'employment_status' => ['required', Rule::in(['Regular', 'Job Order', 'Contract of Service'])],
                'service_start_date' => 'required|date_format:Y-m-d',
                'hris_username' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/'],
                'rfid_number' => 'nullable|string|max:255|unique:employees,rfid_number',
                'salary_grade' => ['nullable', 'string', Rule::in($salaryGrades)],
                'salary_step' => ['nullable', 'required_with:salary_grade', 'string', Rule::in($salarySteps)],
                'salary_schedule_year' => ['nullable', 'required_with:salary_grade', 'integer', 'min:2000', 'max:'.now()->year],
                'monthly_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            ], [], EmployeeImportSheetReader::LABELS);
            $validator->passes();
            if (User::where('email', $data['hris_username'].'@dmw.gov.ph')->exists()) {
                $validator->errors()->add('hris_username', 'This HRIS username already exists.');
            }
            foreach (array_keys($groups) as $field) {
                $value = strtolower((string) ($data[$field] ?? ''));
                $matches = $groups[$field][$value] ?? [];
                if (count($matches) > 1) {
                    $validator->errors()->add($field, EmployeeImportSheetReader::LABELS[$field].' is repeated in rows '.implode(', ', $matches).'.');
                }
            }
            foreach ($data as $field => $value) {
                if (str_starts_with((string) $value, '=')) {
                    $validator->errors()->add($field, 'Replace the spreadsheet formula with the actual value.');
                }
            }
            if ($data['service_start_date'] !== '' && ! $this->normalizeDate($data['service_start_date'])) {
                $validator->errors()->add('service_start_date', 'Invalid or ambiguous date. Choose day/month or month/day order, or enter a date such as 2026-01-31 or 31 Jan 2026.');
            }
            $row['field_errors'] = $validator->errors()->messages();
            $row['errors'] = $validator->errors()->all();
        }
        unset($row);

        return $rows;
    }

    public function create(array $rows): array
    {
        return DB::transaction(function () use ($rows) {
            $review = $this->review($rows);
            foreach ($review as $row) {
                if ($row['errors']) {
                    throw ValidationException::withMessages(['file' => 'The employee data changed since review. Check the records again before creating accounts.']);
                }
            }
            $credentials = [];
            foreach ($review as $row) {
                $data = $row['data'];
                $password = Str::password(16);
                $login = $data['hris_username'].'@dmw.gov.ph';
                $user = new User;
                $user->forceFill([
                    'name' => trim($data['firstname'].' '.$data['lastname']),
                    'email' => $login, 'password' => $password,
                    'email_verified_at' => now(), 'is_approved' => true,
                    'must_change_password' => true, 'account_status' => 'active', 'privacy_consent' => false,
                ])->save();
                unset($data['hris_username']);
                // Bulk onboarding creates personal employee accounts. Work roles remain separately assigned.
                $employee = Employee::create([...$data, 'account_role' => 'employee', 'user_id' => $user->id]);
                app(EmployeeSalaryService::class)->syncPds($employee);
                $employee->ensureLeaveCredits((int) now()->year);
                $credentials[] = [
                    'name' => $user->name, 'username' => $login,
                    'recovery_email' => $employee->notification_email, 'temporary_password' => $password,
                ];
            }

            return $credentials;
        });
    }
}
