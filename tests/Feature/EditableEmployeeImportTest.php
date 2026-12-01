<?php

use App\Models\Employee;
use App\Models\User;
use App\Models\UtilityOption;
use App\Services\BulkEmployeeImportService;
use App\Services\EmployeeImportSheetReader;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function editableImportActor(): User
{
    $user = User::factory()->create(['is_approved' => true, 'must_change_password' => false]);
    Employee::factory()->for($user)->create(['account_role' => 'hrstaff']);

    return $user;
}

function editableXlsx(Spreadsheet $book): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'employee-xlsx-');
    try {
        (new Xlsx($book))->save($path);

        return UploadedFile::fake()->createWithContent('staff.xlsx', file_get_contents($path));
    } finally {
        @unlink($path);
        $book->disconnectWorksheets();
    }
}

function editableRow(): array
{
    return [
        'firstname' => 'Ana', 'lastname' => 'Cruz', 'middlename' => '',
        'contact_number' => '09123456789', 'notification_email' => 'ana.personal@example.test',
        'division' => app(BulkEmployeeImportService::class)->divisions()[0],
        'position' => 'Administrative Assistant', 'employment_status' => 'Regular',
        'service_start_date' => '31 January 2026', 'hris_username' => '', 'rfid_number' => '',
    ];
}

it('downloads a real Excel template with personal email headings', function () {
    $this->actingAs(editableImportActor());
    $response = $this->get(route('employees.bulk.template'))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'template-');
    try {
        file_put_contents($path, $response->streamedContent());
        $reader = new PhpOffice\PhpSpreadsheet\Reader\Xlsx;
        $book = $reader->load($path);
        expect($book->getSheetByName('Employees')->getCell('E1')->getValue())->toBe('Personal Email');
        expect($book->getSheetByName('Employees')->getStyle('K2')->getNumberFormat()->getFormatCode())->toBe('@');
        $book->disconnectWorksheets();
    } finally {
        @unlink($path);
    }
});

it('reads real Excel dates and preserves formatted leading zeroes', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $sheet->fromArray(array_values(editableRow()), null, 'A2');
    $sheet->setCellValue('D2', 9123456789);
    $sheet->getStyle('D2')->getNumberFormat()->setFormatCode('00000000000');
    $sheet->setCellValue('K2', 1234567);
    $sheet->getStyle('K2')->getNumberFormat()->setFormatCode('0000000000');
    $sheet->setCellValue('I2', Date::PHPToExcel(new DateTimeImmutable('2026-01-31')));
    $sheet->getStyle('I2')->getNumberFormat()->setFormatCode('m/d/yyyy');
    $response = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    expect($response->viewData('hasErrors'))->toBeFalse();
    $row = $response->viewData('rows')[0]['data'];
    expect($row['service_start_date'])->toBe('2026-01-31');
    expect($row['contact_number'])->toBe('09123456789');
    expect($row['rfid_number'])->toBe('0001234567');
});

it('maps a custom workbook with title rows then fills missing information in HRIS without reuploading', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('HR List');
    $sheet->setCellValue('A1', 'Department of Migrant Workers');
    $sheet->mergeCells('A1:D1');
    $sheet->fromArray(['Surname', 'Given Name', 'Email Address', 'Date Hired'], null, 'A3');
    $sheet->fromArray(['Cruz', 'Ana', 'ana.personal@example.test', 'January 31, 2026'], null, 'A4');
    $response = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    $source = $response->viewData('source');
    expect($source['header'])->toBe(3);
    $table = $this->post(route('employees.bulk.map'), [
        'source_token' => $source['token'], 'sheet' => 'HR List', 'header' => 3, 'date_order' => 'auto',
        'mapping' => ['lastname' => 0, 'firstname' => 1, 'notification_email' => 2, 'service_start_date' => 3],
        'mode' => 'apply',
    ])->assertOk();
    expect($table->viewData('hasErrors'))->toBeTrue();
    expect($table->viewData('rows')[0]['data']['service_start_date'])->toBe('2026-01-31');
    $fixed = $this->post(route('employees.bulk.review'), [
        'token' => $table->viewData('token'), 'edits' => json_encode([4 => [...editableRow(), 'rfid_number' => '0007654321', 'account_role' => 'admin']]),
    ])->assertOk();
    expect($fixed->viewData('hasErrors'))->toBeFalse();
    expect(User::where('email', 'cruz.ana@dmw.gov.ph')->exists())->toBeFalse();
    $this->post(route('employees.bulk.store'), ['token' => $fixed->viewData('token')])->assertOk();
    $employee = Employee::where('rfid_number', '0007654321')->firstOrFail();
    expect($employee->account_role)->toBe('employee');
    expect($employee->notification_email)->toBe('ana.personal@example.test');
});

it('highlights both sides of duplicates and lets HR fix any field in the table', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $row = [...editableRow(), 'hris_username' => 'same.user', 'rfid_number' => '0001234567'];
    $sheet->fromArray(array_values($row), null, 'A2');
    $sheet->fromArray(array_values($row), null, 'A3');
    $preview = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    foreach ($preview->viewData('rows') as $record) {
        foreach (['notification_email', 'hris_username', 'rfid_number'] as $field) {
            expect(implode(' ', $record['field_errors'][$field]))->toContain('rows 2, 3');
        }
    }
    $second = [...$row, 'firstname' => 'Ben', 'notification_email' => 'ben.personal@example.test', 'hris_username' => '', 'rfid_number' => '0002222222'];
    $checked = $this->post(route('employees.bulk.review'), [
        'token' => $preview->viewData('token'), 'edits' => json_encode([3 => $second]),
    ])->assertOk();
    expect($checked->viewData('hasErrors'))->toBeFalse();
    expect($checked->viewData('rows')[1]['data']['hris_username'])->toBe('cruz.ben');
});

it('flags ambiguous dates until HR chooses their numeric order', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $sheet->fromArray(array_values([...editableRow(), 'service_start_date' => '01/02/2026']), null, 'A2');
    $preview = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    expect($preview->viewData('hasErrors'))->toBeTrue();
    $checked = $this->post(route('employees.bulk.review'), ['token' => $preview->viewData('token'), 'date_order' => 'dmy'])->assertOk();
    expect($checked->viewData('hasErrors'))->toBeFalse();
    expect($checked->viewData('rows')[0]['data']['service_start_date'])->toBe('2026-02-01');
});

it('does not evaluate uploaded formulas and lets HR replace them with actual values', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $sheet->fromArray(array_values([...editableRow(), 'contact_number' => '=1+1']), null, 'A2');
    $preview = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    expect($preview->viewData('rows')[0]['data']['contact_number'])->toBe('=1+1');
    expect(implode(' ', $preview->viewData('rows')[0]['field_errors']['contact_number']))->toContain('actual value');
    $fixed = $this->post(route('employees.bulk.review'), [
        'token' => $preview->viewData('token'), 'edits' => json_encode([2 => ['contact_number' => '09123456789']]),
    ])->assertOk();
    expect($fixed->viewData('hasErrors'))->toBeFalse();
});

it('accepts common written dates but rejects impossible dates', function ($input, $expected) {
    expect(app(BulkEmployeeImportService::class)->normalizeDate($input))->toBe($expected);
})->with([
    ['2026-01-31', '2026-01-31'], ['2026/01/31', '2026-01-31'],
    ['31/01/2026', '2026-01-31'], ['01/31/2026', '2026-01-31'],
    ['31 Jan 2026', '2026-01-31'], ['January 31, 2026', '2026-01-31'],
    ['31-01-2026', '2026-01-31'], ['01/02/2026', null], ['31/02/2026', null],
]);

it('allows choosing another worksheet and protects mapping state from other users', function () {
    $actor = editableImportActor();
    $this->actingAs($actor);
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Cover')->setCellValue('A1', 'Employee list attached');
    $sheet = $book->createSheet()->setTitle('Staff');
    $sheet->fromArray(['Surname', 'Given Name'], null, 'A2');
    $sheet->fromArray(['Cruz', 'Ana'], null, 'A3');
    $preview = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    $source = $preview->viewData('source');
    $mapping = $this->post(route('employees.bulk.map'), [
        'source_token' => $source['token'], 'sheet' => 'Staff', 'header' => 2, 'date_order' => 'auto', 'mode' => 'headers',
    ])->assertOk();
    expect($mapping->viewData('source')['sheet'])->toBe('Staff');
    expect($mapping->viewData('mapping')['lastname'])->toBe('0');
    $this->actingAs(editableImportActor())->post(route('employees.bulk.map'), [
        'source_token' => $source['token'], 'sheet' => 'Staff', 'header' => 2, 'date_order' => 'auto', 'mode' => 'headers',
    ])->assertSessionHasErrors('file');
});

it('includes the current active divisions as Excel dropdown choices', function () {
    $this->actingAs(editableImportActor());
    UtilityOption::create(['group_key' => 'divisions', 'label' => 'New Test Division', 'value' => 'New Test Division', 'sort_order' => 99, 'is_active' => true]);
    $response = $this->get(route('employees.bulk.template'))->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'division-template-');
    try {
        file_put_contents($path, $response->streamedContent());
        $book = (new PhpOffice\PhpSpreadsheet\Reader\Xlsx)->load($path);
        $sheet = $book->getSheetByName('Employees');
        foreach (['F2', 'F201'] as $cell) {
            $rule = $sheet->getDataValidation($cell);
            expect($rule->getType())->toBe('list');
            expect($rule->getFormula1())->toBe('=EmployeeDivisions');
            expect($rule->getShowDropDown())->toBeTrue();
        }
        $range = $book->getNamedRange('EmployeeDivisions');
        expect($range)->not->toBeNull();
        $options = $book->getSheetByName('DivisionOptions');
        expect($options->getSheetState())->toBe('veryHidden');
        expect(array_column($options->toArray(), 0))->toContain('New Test Division');
        $book->disconnectWorksheets();
        expect(array_keys(app(EmployeeImportSheetReader::class)->read($path, 'xlsx')))->not->toContain('DivisionOptions');
    } finally {
        @unlink($path);
    }
});

it('shows shared entry tabs and uses compact accessible cell errors', function () {
    $this->actingAs(editableImportActor());
    foreach (['employees.create', 'employees.bulk.index'] as $route) {
        $this->get(route($route))->assertOk()->assertSee('Add Employee List')
            ->assertSee('Add Employee')->assertSee('Back')->assertDontSee('&lt; back', false);
    }
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $sheet->fromArray(array_values([...editableRow(), 'contact_number' => '123']), null, 'A2');
    $response = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    $response->assertSee('Use 11 digits.')->assertDontSee('The Contact Number field must be 11 digits.')
        ->assertDontSee('class="sr-only" for="import-2-contact_number"', false)
        ->assertSee('aria-label="Contact Number for row 2"', false);
});

it('shows date-order controls only for ambiguous dates and hides them after resolution', function () {
    $this->actingAs(editableImportActor());
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array_values(EmployeeImportSheetReader::LABELS), null, 'A1');
    $sheet->fromArray(array_values(editableRow()), null, 'A2');
    $normal = $this->post(route('employees.bulk.preview'), ['file' => editableXlsx($book)])->assertOk();
    $normal->assertDontSee('Read dates as');
    $ambiguous = $this->post(route('employees.bulk.review'), [
        'token' => $normal->viewData('token'), 'edits' => json_encode([2 => ['service_start_date' => '01/02/2026']]),
    ])->assertOk();
    $ambiguous->assertSee('Read dates as');
    $resolved = $this->post(route('employees.bulk.review'), [
        'token' => $ambiguous->viewData('token'), 'date_order' => 'dmy',
    ])->assertOk();
    $resolved->assertDontSee('Read dates as');
    expect($resolved->viewData('rows')[0]['data']['service_start_date'])->toBe('2026-02-01');
});
