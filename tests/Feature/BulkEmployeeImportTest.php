<?php

use App\Models\Employee;
use App\Models\User;
use App\Services\BulkEmployeeImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

function bulkImportActor(string $role = 'hrstaff'): User
{
    $user = User::factory()->create(['is_approved' => true, 'must_change_password' => false]);
    Employee::factory()->for($user)->create(['account_role' => $role]);
    return $user;
}

function bulkImportRow(string $username = 'bulk.ana'): array
{
    return [
        'firstname' => 'Ana', 'lastname' => 'Cruz', 'middlename' => '',
        'contact_number' => '09123456789', 'notification_email' => $username.'@example.test',
        'division' => app(BulkEmployeeImportService::class)->divisions()[0],
        'position' => 'Administrative Assistant', 'employment_status' => 'Regular',
        'service_start_date' => now()->startOfYear()->toDateString(),
        'hris_username' => $username, 'rfid_number' => '0001234567',
    ];
}

function bulkImportFile(array $rows, ?array $headers = null): UploadedFile
{
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    foreach ([$headers ?? BulkEmployeeImportService::HEADERS, ...array_map('array_values', $rows)] as $line => $cells) {
        foreach ($cells as $column => $value) {
            $sheet->setCellValueExplicit([$column + 1, $line + 1], (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'bulk-xlsx-');
    try {
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        return UploadedFile::fake()->createWithContent('employees.xlsx', file_get_contents($path));
    } finally {
        @unlink($path);
        $book->disconnectWorksheets();
    }
}

it('previews without saving then creates all accounts with PDS and one-time credentials', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $this->actingAs(bulkImportActor());
    $baseline = Employee::count();
    $first = bulkImportRow();
    $second = [...bulkImportRow('bulk.ben'), 'firstname' => 'Ben', 'rfid_number' => '0001234568'];
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([$first, $second])])->assertOk();
    expect(Employee::count())->toBe($baseline);
    expect($preview->viewData('hasErrors'))->toBeFalse();
    $token = $preview->viewData('token');
    $response = $this->post(route('employees.bulk.store'), ['token' => $token])->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $accounts = $response->viewData('credentials');
    expect($accounts)->toHaveCount(2);
    expect(array_column($accounts, 'email_status'))->toBe(['sent', 'sent']);
    \Illuminate\Support\Facades\Mail::assertSentCount(2);
    foreach ($accounts as $account) {
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\HrisAccountCreatedMail::class, fn ($mail) => $mail->hasTo($account['recovery_email']) && $mail->hrisUsername === $account['username'] && $mail->temporaryPassword === $account['temporary_password']);
    }
    $employee = Employee::where('rfid_number', '0001234567')->firstOrFail();
    expect(Employee::count())->toBe($baseline + 2);
    expect($employee->account_role)->toBe('employee');
    expect($employee->contact_number)->toBe('09123456789');
    expect($employee->user->must_change_password)->toBeTrue();
    expect($employee->user->is_approved)->toBeTrue();
    expect($employee->user->email_verified_at)->not->toBeNull();
    expect(Hash::check($accounts[0]['temporary_password'], $employee->user->password))->toBeTrue();
    expect($accounts[0]['temporary_password'])->not->toBe($accounts[1]['temporary_password']);
    expect($employee->pdsPersonal->email_address)->toBe($first['notification_email']);
    expect($employee->pdsWorkExperiences()->count())->toBe(1);
    $this->post(route('employees.bulk.store'), ['token' => $token])->assertSessionHasErrors('file');
    expect(Employee::count())->toBe($baseline + 2);
    $this->get(route('employees.bulk.index'))->assertOk()->assertDontSee($accounts[0]['temporary_password']);
});

it('shows row errors and blocks the entire batch for duplicate or invalid data', function () {
    $this->actingAs(bulkImportActor());
    $row = bulkImportRow();
    $bad = [...$row, 'firstname' => '', 'contact_number' => '123', 'service_start_date' => 'not-a-date'];
    $response = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([$row, $bad])])->assertOk();
    expect($response->viewData('hasErrors'))->toBeTrue();
    expect($response->viewData('rows')[1]['errors'])->not->toBeEmpty();
    expect(User::where('email', 'bulk.ana@dmw.gov.ph')->exists())->toBeFalse();
    $invalid = $this->post(route('employees.bulk.store'), ['token' => $response->viewData('token')])->assertOk();
    expect($invalid->viewData('hasErrors'))->toBeTrue();
});

it('rechecks database collisions on confirmation and never partially saves', function () {
    $this->actingAs(bulkImportActor());
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([
        bulkImportRow('bulk.first'), [...bulkImportRow('bulk.second'), 'rfid_number' => '0009876543'],
    ])])->assertOk();
    User::factory()->create(['email' => 'bulk.second@dmw.gov.ph']);
    $invalid = $this->post(route('employees.bulk.store'), ['token' => $preview->viewData('token')])->assertOk();
    expect($invalid->viewData('hasErrors'))->toBeTrue();
    expect(User::where('email', 'bulk.first@dmw.gov.ph')->exists())->toBeFalse();
});

it('supports custom columns and keeps previews usable without a time deadline', function () {
    $this->actingAs(bulkImportActor());
    $custom = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([bulkImportRow()], ['wrong'])])->assertOk();
    expect($custom->viewData('source'))->not->toBeNull();
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([bulkImportRow()])])->assertOk();
    $this->travel(31)->minutes();
    $this->post(route('employees.bulk.store'), ['token' => $preview->viewData('token')])->assertOk();
    expect(User::where('email', 'bulk.ana@dmw.gov.ph')->exists())->toBeTrue();
});

it('clears the temporary upload and preview when the employee list page is reloaded', function () {
    $this->actingAs(bulkImportActor());

    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([bulkImportRow()])])->assertOk();
    expect($preview->viewData('rows'))->not->toBeEmpty();

    $reloaded = $this->get(route('employees.bulk.index'))->assertOk();
    expect($reloaded->viewData('rows'))->toBeNull()
        ->and($reloaded->viewData('source'))->toBeNull()
        ->and($reloaded->viewData('currentFilename'))->toBe('');
    $reloaded->assertSee('Click to upload or drag and drop')
        ->assertDontSee('employees.xlsx');
});

it('limits imports and keeps database duplicates visible during preview', function () {
    $this->actingAs(bulkImportActor());
    User::factory()->create(['email' => 'bulk.ana@dmw.gov.ph']);
    $response = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([bulkImportRow()])])->assertOk();
    expect($response->viewData('hasErrors'))->toBeTrue();
    expect(implode(' ', $response->viewData('rows')[0]['errors']))->toContain('username already exists');
    $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile(array_fill(0, 201, bulkImportRow()))])->assertSessionHasErrors('file');
});

it('allows HR and Admin to download a valid template', function ($role) {
    $this->actingAs(bulkImportActor($role));
    $this->get(route('employees.bulk.index'))->assertOk()->assertSee('Add Employee List');
    $response = $this->get(route('employees.bulk.template'))->assertOk();
    expect(substr($response->streamedContent(), 0, 2))->toBe('PK');
})->with(['admin', 'hrstaff']);

it('rejects bulk import endpoints for other work and employee roles', function ($role) {
    $this->actingAs(bulkImportActor($role));
    $this->get(route('employees.bulk.index'))->assertForbidden();
    $this->get(route('employees.bulk.template'))->assertForbidden();
    $this->post(route('employees.bulk.preview'))->assertForbidden();
    $this->post(route('employees.bulk.store'))->assertForbidden();
    $this->post(route('employees.bulk.review'))->assertForbidden();
    $this->post(route('employees.bulk.map'))->assertForbidden();
})->with(['employee', 'chief', 'regionaldirector', 'recordofficer']);

it('rolls back the full batch if employee initialization fails partway through', function () {
    $this->actingAs(bulkImportActor());
    $service = app(BulkEmployeeImportService::class);
    $rows = [
        ['line' => 2, 'data' => bulkImportRow('rollback.first')],
        ['line' => 3, 'data' => [...bulkImportRow('rollback.second'), 'rfid_number' => '0008888888']],
    ];
    $baseline = Employee::count();
    $salary = Mockery::mock(\App\Services\EmployeeSalaryService::class)->makePartial();
    $salary->shouldReceive('syncPds')->once()->passthru()->ordered();
    $salary->shouldReceive('syncPds')->once()->andThrow(new RuntimeException('Test initialization failure'))->ordered();
    $this->app->instance(\App\Services\EmployeeSalaryService::class, $salary);
    expect(fn () => $service->create($rows))->toThrow(RuntimeException::class, 'Test initialization failure');
    expect(Employee::count())->toBe($baseline);
    expect(User::whereIn('email', ['rollback.first@dmw.gov.ph', 'rollback.second@dmw.gov.ph'])->exists())->toBeFalse();
});

it('accepts reordered columns while preserving leading zeroes', function () {
    $this->actingAs(bulkImportActor());
    $data = array_reverse(bulkImportRow(), true);
    $response = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([$data], array_keys($data))])->assertOk();
    expect($response->viewData('hasErrors'))->toBeFalse();
    expect($response->viewData('rows')[0]['data']['rfid_number'])->toBe('0001234567');
});

it('suggests available usernames for blank cells and respects explicit usernames in the batch', function () {
    $this->actingAs(bulkImportActor());
    User::factory()->create(['email' => 'cruz.ana@dmw.gov.ph']);
    $rows = [
        [...bulkImportRow('first'), 'hris_username' => ''],
        [...bulkImportRow('second'), 'hris_username' => '', 'rfid_number' => '0002222222'],
        [...bulkImportRow('third'), 'hris_username' => 'cruz.ana2', 'rfid_number' => '0003333333'],
    ];
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile($rows)])->assertOk();
    expect($preview->viewData('hasErrors'))->toBeFalse();
    expect(array_column(array_column($preview->viewData('rows'), 'data'), 'hris_username'))
        ->toBe(['cruz.ana3', 'cruz.ana4', 'cruz.ana2']);
});

it('allows omitting the username column and lets HR edit the suggestion before creation', function () {
    $this->actingAs(bulkImportActor());
    $row = bulkImportRow();
    unset($row['hris_username']);
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([$row], array_keys($row))])->assertOk();
    expect($preview->viewData('hasErrors'))->toBeFalse();
    expect($preview->viewData('rows')[0]['data']['hris_username'])->toBe('cruz.ana');
    $preview->assertSee('id="import-2-hris_username"', false);
    $checked = $this->post(route('employees.bulk.review'), [
        'token' => $preview->viewData('token'), 'usernames' => [2 => ' ANA.CUSTOM '],
    ])->assertOk();
    expect($checked->viewData('rows')[0]['data']['hris_username'])->toBe('ana.custom');
    expect(User::where('email', 'ana.custom@dmw.gov.ph')->exists())->toBeFalse();
    $this->post(route('employees.bulk.store'), [
        'token' => $checked->viewData('token'), 'usernames' => [2 => 'ana.final'],
    ])->assertOk();
    expect(User::where('email', 'ana.final@dmw.gov.ph')->exists())->toBeTrue();
    expect(User::where('email', 'ana.custom@dmw.gov.ph')->exists())->toBeFalse();
});

it('blocks duplicate edited usernames and can recheck corrections without uploading again', function () {
    $this->actingAs(bulkImportActor());
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([
        bulkImportRow('first'), [...bulkImportRow('second'), 'rfid_number' => '0002222222'],
    ])])->assertOk();
    $bad = $this->post(route('employees.bulk.store'), [
        'token' => $preview->viewData('token'), 'usernames' => [2 => 'same.name', 3 => 'same.name'],
    ])->assertOk();
    expect($bad->viewData('hasErrors'))->toBeTrue();
    expect(User::where('email', 'same.name@dmw.gov.ph')->exists())->toBeFalse();
    $fixed = $this->post(route('employees.bulk.review'), [
        'token' => $bad->viewData('token'), 'usernames' => [2 => 'same.name', 3 => ''],
    ])->assertOk();
    expect($fixed->viewData('hasErrors'))->toBeFalse();
    expect($fixed->viewData('rows')[1]['data']['hris_username'])->toBe('cruz.ana');
});


it('keeps bulk accounts when one email fails and reports each result', function () {
    config(['mail.default' => 'brevo', 'services.brevo.key' => 'test-key',
        'mail.from.address' => 'sender@example.test', 'mail.from.name' => 'DMW HRIS']);
    \Illuminate\Support\Facades\Mail::purge('brevo');
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake(['api.brevo.com/v3/smtp/email' => \Illuminate\Support\Facades\Http::sequence()
        ->push(['messageId' => '<first>'], 201)->push(['message' => 'rejected'], 400)]);
    $this->actingAs(bulkImportActor());
    $preview = $this->post(route('employees.bulk.preview'), ['file' => bulkImportFile([
        bulkImportRow('mail.first'), [...bulkImportRow('mail.second'), 'rfid_number' => '0009999999'],
    ])])->assertOk();
    $response = $this->post(route('employees.bulk.store'), ['token' => $preview->viewData('token')])->assertOk();
    expect(array_column($response->viewData('credentials'), 'email_status'))->toBe(['sent', 'failed']);
    expect(User::whereIn('email', ['mail.first@dmw.gov.ph', 'mail.second@dmw.gov.ph'])->count())->toBe(2);
    $response->assertSee('1 email(s) sent')->assertSee('1 not sent')->assertSee('Not sent');
});

it('uses the same account email service for individual employee creation and preserves failure credentials', function () {
    $this->actingAs(bulkImportActor());
    \Illuminate\Support\Facades\Mail::fake();
    $response = $this->post(route('employees.store'), [...bulkImportRow('single.mail'), 'account_role' => 'employee']);
    $response->assertRedirect(route('employees.index'))->assertSessionMissing('error');
    \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\HrisAccountCreatedMail::class,
        fn ($mail) => $mail->hasTo('single.mail@example.test') && $mail->hrisUsername === 'single.mail@dmw.gov.ph');

    config(['mail.default' => 'disabled']);
    $failed = $this->post(route('employees.store'), [...bulkImportRow('single.failed'), 'rfid_number' => '0008888888', 'account_role' => 'employee']);
    $failed->assertRedirect(route('employees.index'))->assertSessionHas('error')->assertSessionHas('account_credentials');
    expect(User::where('email', 'single.failed@dmw.gov.ph')->exists())->toBeTrue();
});

