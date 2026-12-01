<?php

use App\Models\Employee;
use App\Models\SalaryRate;
use App\Models\User;
use Illuminate\Http\UploadedFile;

function salaryImportActor(string $role = 'hrstaff'): User
{
    $user = User::factory()->create(['must_change_password' => false]);
    Employee::factory()->for($user)->create(['account_role' => $role]);

    return $user->fresh();
}

function salaryImportPdf(string $content): UploadedFile
{
    $handle = fopen('php://temp', 'w+');
    fwrite($handle, $content);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        $rows[] = $row;
    }
    fclose($handle);
    $columns = max(array_map('count', $rows));
    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(false);
    $pdf->SetFont('helvetica', '', 9);
    $pdf->AddPage();
    $width = 277 / $columns;
    $header = $rows[0];
    foreach ($rows as $index => $row) {
        if ($index > 0 && $index % 18 === 0) {
            $pdf->AddPage();
            foreach ($header as $cell) {
                $pdf->Cell($width, 7, $cell, 1, 0, 'C');
            }
            $pdf->Ln();
        }
        foreach (array_pad($row, $columns, '') as $cell) {
            $pdf->Cell($width, 7, $cell, 1, 0, 'C');
        }
        $pdf->Ln();
    }

    return UploadedFile::fake()->createWithContent('salary-rates.pdf', $pdf->Output('', 'S'));
}

function salaryImportDraft(User $user): array
{
    return session()->get('salary_import.'.$user->id);
}

function salaryImportReview(array $draft, string $intent = 'save'): array
{
    return ['token' => $draft['token'], 'intent' => $intent, 'rows_payload' => json_encode($draft['rows'])];
}

test('salary PDF preview writes no rates until HR explicitly saves checked rows', function () {
    $hr = salaryImportActor();
    $this->actingAs($hr)->get(route('utilities.index', ['tab' => 'salary-schedule']))->assertOk()->assertSee('Preview File')->assertDontSee('Excel Template');
    $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Year,Salary Grade,Step,Monthly Salary\n2027,11,1,31705\n2027,SG 11,Step 2,31820.50\n")])->assertSessionHasNoErrors()->assertRedirect(route('utilities.salary-rates.import.show'));
    $this->assertDatabaseCount('salary_rates', 0);
    $draft = salaryImportDraft($hr);
    expect($draft['rows'])->toHaveCount(2)->and($draft['rows'][0]['salary_grade'])->toBe('SG 11')->and($draft['rows'][0]['errors'])->toBe([]);
    $this->get(route('utilities.salary-rates.import.show'))->assertOk()->assertSee('Check Records')->assertSee('Save Salary Rates');
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft, 'check'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('salary_rates', 0);
    $draft['rows'][0]['monthly_salary'] = '32,100.25';
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft))->assertSessionHasNoErrors()->assertRedirect(route('utilities.index', ['tab' => 'salary-schedule']));
    $this->assertDatabaseHas('salary_rates', ['year' => 2027, 'salary_grade' => 'SG 11', 'salary_step' => 'Step 1', 'monthly_salary' => 32100.25, 'is_active' => 1]);
    $this->assertDatabaseCount('salary_rates', 2);
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft))->assertStatus(409);
});

test('salary matrix PDF expands steps and uses selected year without calculating text formulas', function () {
    $hr = salaryImportActor();
    $file = salaryImportPdf("Salary Grade,Step 1,Step 2\n1,14634,14750\n2,=100+1,15000\n");
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => $file])->assertSessionHasNoErrors();
    $draft = salaryImportDraft($hr);
    expect($draft['rows'])->toHaveCount(4)->and($draft['rows'][0]['year'])->toBe('2027')
        ->and($draft['rows'][2]['monthly_salary'])->toBe('=100+1')->and($draft['rows'][2]['errors'])->not->toBeEmpty();
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft))->assertRedirect(route('utilities.salary-rates.import.show'));
    $this->assertDatabaseCount('salary_rates', 0);
});

test('duplicate existing archived and invalid salary rows block the whole import', function () {
    $hr = salaryImportActor();
    $rate = SalaryRate::create(['year' => 2027, 'salary_grade' => 'SG 1', 'salary_step' => 'Step 1', 'monthly_salary' => 10000, 'is_active' => true]);
    $rate->delete();
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Grade,Step,Salary\n1,1,20000\n2,1,21000\n2,1,22000\n99,9,0\n")])->assertSessionHasNoErrors();
    $draft = salaryImportDraft($hr);
    foreach ($draft['rows'] as $row) {
        expect($row['errors'])->not->toBeEmpty();
    }
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft));
    expect(SalaryRate::withTrashed()->count())->toBe(1)->and((float) $rate->fresh()->monthly_salary)->toBe(10000.0);
});

test('salary save rechecks conflicts introduced after preview and creates no partial records', function () {
    $hr = salaryImportActor();
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Grade,Step,Salary\n1,1,20000\n2,1,21000\n")])->assertSessionHasNoErrors();
    $draft = salaryImportDraft($hr);
    SalaryRate::create(['year' => 2027, 'salary_grade' => 'SG 2', 'salary_step' => 'Step 1', 'monthly_salary' => 9999, 'is_active' => true]);
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft));
    $this->assertDatabaseCount('salary_rates', 1);
    $this->assertDatabaseMissing('salary_rates', ['salary_grade' => 'SG 1']);
});

test('new salary uploads replace old previews and cancel discards without saving', function () {
    $hr = salaryImportActor();
    $this->actingAs($hr);
    foreach ([1, 2] as $grade) {
        $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Grade,Step,Salary\n$grade,1,20000\n")])->assertSessionHasNoErrors();
        if ($grade === 1) {
            $old = salaryImportDraft($hr);
        }
    }
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($old))->assertStatus(409);
    $this->delete(route('utilities.salary-rates.import.cancel'))->assertRedirect(route('utilities.index', ['tab' => 'salary-schedule']));
    $this->get(route('utilities.salary-rates.import.show'))->assertRedirect();
    $this->assertDatabaseCount('salary_rates', 0);
});

test('only HR and admin can upload preview save or cancel salary imports', function () {
    $employee = salaryImportActor('employee');
    $this->actingAs($employee);
    $this->post(route('utilities.salary-rates.import.preview'))->assertForbidden();
    $this->post(route('utilities.salary-rates.import.review'))->assertForbidden();
    $this->get(route('utilities.salary-rates.import.show'))->assertForbidden();
    $this->delete(route('utilities.salary-rates.import.cancel'))->assertForbidden();
    $this->actingAs(salaryImportActor('admin'))->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Grade,Step,Salary\n1,1,20000\n")])->assertSessionHasNoErrors();
});

test('unrecognized salary files and malformed preview payloads cannot create rates', function () {
    $hr = salaryImportActor();
    $this->actingAs($hr);
    $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Other,Columns\nNot,a salary schedule\n")])->assertSessionHasErrors('salary_file');
    $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Grade,Step,Salary\n1,1,20000\n")])->assertSessionHasNoErrors();
    $draft = salaryImportDraft($hr);
    $this->post(route('utilities.salary-rates.import.review'), [...salaryImportReview($draft), 'rows_payload' => '{invalid'])->assertSessionHasErrors('rows_payload');
    $this->assertDatabaseCount('salary_rates', 0);
});

test('multi-page PDF previews and imports a complete 33 grade eight step schedule', function () {
    $hr = salaryImportActor();
    $content = 'Salary Grade,'.implode(',', array_map(fn ($step) => 'Step '.$step, range(1, 8)))."\n";
    for ($grade = 1; $grade <= 33; $grade++) {
        $content .= $grade.','.implode(',', array_map(fn ($step) => 14000 + $grade * 1000 + $step, range(1, 8)))."\n";
    }
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf($content)])->assertSessionHasNoErrors();
    $draft = salaryImportDraft($hr);
    expect($draft['rows'])->toHaveCount(264)->and(collect($draft['rows'])->every(fn ($row) => $row['errors'] === []))->toBeTrue();
    $this->assertDatabaseCount('salary_rates', 0);
    $this->post(route('utilities.salary-rates.import.review'), salaryImportReview($draft))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('salary_rates', 264);
    foreach ($draft['rows'] as $row) {
        $grade = (int) substr($row['salary_grade'], 3);
        $step = (int) substr($row['salary_step'], 5);
        expect((float) $row['monthly_salary'])->toBe((float) (14000 + $grade * 1000 + $step));
    }
});

test('salary uploader uses a year dropdown and rejects non PDF files or unreadable scans', function () {
    $this->actingAs(salaryImportActor());
    $response = $this->get(route('utilities.index', ['tab' => 'salary-schedule']))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//select[@name="import_year"]')->length)->toBe(1)
        ->and($xpath->query('//input[@name="salary_file"]')->item(0)->getAttribute('accept'))->toContain('.pdf')->not->toContain('.xlsx');
    $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => UploadedFile::fake()->createWithContent('salary.csv', "Grade,Step,Salary\n1,1,20000")])->assertSessionHasErrors('salary_file');
    $pdf = new TCPDF;
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();
    $pdf->Rect(10, 10, 20, 20);
    $this->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => UploadedFile::fake()->createWithContent('scanned.pdf', $pdf->Output('', 'S'))])->assertSessionHasErrors('salary_file');
    $this->assertDatabaseCount('salary_rates', 0);
});

test('PDF salary columns keep empty steps aligned and accept formatted amounts', function () {
    $hr = salaryImportActor();
    $file = salaryImportPdf("Salary Grade,Step 1,Step 2,Step 3\n1,\"31,705.25\",,33000\n2,,34000,35000\n");
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => $file])->assertSessionHasNoErrors();
    $rows = salaryImportDraft($hr)['rows'];
    expect($rows)->toHaveCount(4)->and(array_column($rows, 'salary_step'))->toBe(['Step 1', 'Step 3', 'Step 2', 'Step 3'])
        ->and((float) $rows[0]['monthly_salary'])->toBe(31705.25)->and((float) $rows[2]['monthly_salary'])->toBe(34000.0);
});

test('PDF partial schedules can include one explicitly named salary step', function () {
    $this->actingAs($hr = salaryImportActor())->post(route('utilities.salary-rates.import.preview'), ['import_year' => 2027, 'salary_file' => salaryImportPdf("Salary Grade,Step 1\n1,20000\n")])->assertSessionHasNoErrors();
    expect(salaryImportDraft($hr)['rows'])->toHaveCount(1)->and(salaryImportDraft($hr)['rows'][0]['salary_step'])->toBe('Step 1');
});


test('salary PDF upload accepts 20 MB and rejects files above the limit', function () {
    $hr = salaryImportActor();
    $content = "Year,Salary Grade,Step,Monthly Salary\n2027,11,1,31705\n";
    $this->actingAs($hr)->post(route('utilities.salary-rates.import.preview'), [
        'import_year' => 2027, 'salary_file' => salaryImportPdf($content)->size(20480),
    ])->assertSessionHasNoErrors()->assertRedirect(route('utilities.salary-rates.import.show'));
    $this->post(route('utilities.salary-rates.import.preview'), [
        'import_year' => 2027, 'salary_file' => salaryImportPdf($content)->size(20481),
    ])->assertSessionHasErrors('salary_file');
    $this->assertDatabaseCount('salary_rates', 0);
});
