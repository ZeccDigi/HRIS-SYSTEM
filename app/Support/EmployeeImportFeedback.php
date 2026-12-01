<?php

namespace App\Support;

use Illuminate\Support\Str;

class EmployeeImportFeedback
{
    public static function compact(string $error, string $field): string
    {
        return match (true) {
            str_contains($error, 'field is required') => 'Required.',
            $field === 'contact_number' && str_contains($error, '11 digits') => 'Use 11 digits.',
            str_contains($error, 'already been taken') => 'Already used.',
            str_contains($error, 'username already exists') => 'Username already used.',
            str_contains($error, 'is repeated in rows') => 'Matches rows '.Str::after($error, 'is repeated in rows '),
            str_contains($error, 'Invalid or ambiguous date') => 'Choose date order or use 31 Jan 2026.',
            default => $error,
        };
    }
}
