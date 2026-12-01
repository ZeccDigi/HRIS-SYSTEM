<?php

use App\Models\Employee;
use App\Models\User;
use App\Services\BulkEmployeeImportService;
use App\Services\EmployeeImportSheetReader;
use Illuminate\Http\UploadedFile;

function pdfImportActor(): User
{
    $user = User::factory()->create(['is_approved' => true, 'must_change_password' => false]);
    Employee::factory()->for($user)->create(['account_role' => 'hrstaff']);
    return $user;
}

function pdfEmployeeList(int $pages = 1, bool $blank = false): UploadedFile
{
    $pdf = new TCPDF('L', 'pt', 'A4', true, 'UTF-8', false);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(20, 20, 20);
    $pdf->SetAutoPageBreak(false);
    $pdf->SetFont('helvetica', '', 10);
    for ($page = 0; $page < $pages; $page++) {
        $pdf->AddPage();
        if ($blank) continue;
        $pdf->Text(30, 30, 'DMW Employee List');
        foreach ([30 => 'Surname', 180 => 'Given Name', 330 => 'Personal Email'] as $x => $heading) $pdf->Text($x, 60, $heading);
        $pdf->Text(30, 85, 'Cruz');
        $pdf->Text(180, 85, $page === 0 ? 'Ana' : 'Ben');
        $pdf->Text(330, 85, $page === 0 ? 'ana.personal@example.test' : 'ben.personal@example.test');
        $pdf->Text(30, 110, 'Page '.($page + 1));
    }
    return UploadedFile::fake()->createWithContent('employees.pdf', $pdf->Output('', 'S'));
}

it('opens PDF tables in mapping then an editable table without saving employees', function () {
    $this->actingAs(pdfImportActor());
    $baseline = Employee::count();
    $response = $this->post(route('employees.bulk.preview'), ['file' => pdfEmployeeList()])->assertOk();
    $source = $response->viewData('source');
    expect($source['kind'])->toBe('pdf');
    expect($source['header'])->toBe(2);
    $grid = $source['sheets']['PDF Employee List'];
    expect($grid[3])->toBe(['Cruz', 'Ana', 'ana.personal@example.test']);
    $table = $this->post(route('employees.bulk.map'), [
        'source_token' => $source['token'], 'sheet' => 'PDF Employee List', 'header' => 2,
        'mapping' => ['lastname' => 0, 'firstname' => 1, 'notification_email' => 2],
        'date_order' => 'auto', 'mode' => 'apply',
    ])->assertOk();
    expect(Employee::count())->toBe($baseline);
    expect($table->viewData('hasErrors'))->toBeTrue();
    $record = [
        'contact_number' => '09123456789', 'division' => app(BulkEmployeeImportService::class)->divisions()[0],
        'position' => 'Administrative Assistant', 'employment_status' => 'Regular',
        'service_start_date' => '31 Jan 2026', 'rfid_number' => '0001234567',
    ];
    $checked = $this->post(route('employees.bulk.review'), [
        'token' => $table->viewData('token'), 'edits' => json_encode([3 => $record]), 'omit' => json_encode(array_column(array_slice($table->viewData('rows'), 1), 'line')),
    ])->assertOk();
    $this->assertFalse($checked->viewData('hasErrors'), json_encode($checked->viewData('rows')));
    expect($checked->viewData('rows'))->toHaveCount(1);
    $this->post(route('employees.bulk.store'), ['token' => $checked->viewData('token')])->assertOk();
    $employee = Employee::where('rfid_number', '0001234567')->firstOrFail();
    expect($employee->firstname)->toBe('Ana');
    expect($employee->lastname)->toBe('Cruz');
    expect($employee->notification_email)->toBe('ana.personal@example.test');
    expect(Employee::count())->toBe($baseline + 1);
});

it('combines PDF pages and removes repeated headings while retaining reviewable footers', function () {
    $this->actingAs(pdfImportActor());
    $response = $this->post(route('employees.bulk.preview'), ['file' => pdfEmployeeList(2)])->assertOk();
    $grid = $response->viewData('source')['sheets']['PDF Employee List'];
    expect(collect($grid)->filter(fn ($row) => $row[0] === 'Surname'))->toHaveCount(1);
    expect(collect($grid)->filter(fn ($row) => in_array($row[1], ['Ana', 'Ben'], true)))->toHaveCount(2);
});

it('reports unreadable or oversized PDF page counts without creating any accounts', function () {
    $this->actingAs(pdfImportActor());
    $baseline = Employee::count();
    $this->post(route('employees.bulk.preview'), ['file' => pdfEmployeeList(1, true)])->assertSessionHasErrors('file');
    $this->post(route('employees.bulk.preview'), [
        'file' => UploadedFile::fake()->createWithContent('bad.pdf', 'not a PDF'),
    ])->assertSessionHasErrors('file');
    $this->post(route('employees.bulk.preview'), ['file' => pdfEmployeeList(21)])->assertSessionHasErrors('file');
    expect(Employee::count())->toBe($baseline);
});

it('rejects CSV uploads after replacing that option with PDF', function () {
    $this->actingAs(pdfImportActor());
    $this->post(route('employees.bulk.preview'), [
        'file' => UploadedFile::fake()->createWithContent('staff.csv', "firstname,lastname\nAna,Cruz\n"),
    ])->assertSessionHasErrors('file');
    $this->get(route('employees.bulk.index'))->assertOk()->assertSee('XLSX or PDF')->assertDontSee('CSV template');
});

it('does not create accounts when every imported row is skipped', function () {
    $this->actingAs(pdfImportActor());
    $preview = $this->post(route('employees.bulk.preview'), ['file' => pdfEmployeeList()])->assertOk();
    $source = $preview->viewData('source');
    $table = $this->post(route('employees.bulk.map'), [
        'source_token' => $source['token'], 'sheet' => 'PDF Employee List', 'header' => 2,
        'mapping' => ['lastname' => 0, 'firstname' => 1, 'notification_email' => 2], 'date_order' => 'auto', 'mode' => 'apply',
    ])->assertOk();
    $response = $this->post(route('employees.bulk.store'), [
        'token' => $table->viewData('token'), 'omit' => json_encode(array_column($table->viewData('rows'), 'line')),
    ])->assertOk();
    $response->assertSee('Keep at least one employee row');
    expect(User::where('email', 'cruz.ana@dmw.gov.ph')->exists())->toBeFalse();
});

