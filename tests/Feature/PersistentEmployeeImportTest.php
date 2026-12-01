<?php

use App\Models\Employee;
use App\Models\EmployeeImportDraft;
use App\Models\User;
use App\Services\BulkEmployeeImportService;
use App\Services\EmployeeImportSheetReader;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function persistentImportActor(): User
{
    $user = User::factory()->create(['is_approved' => true, 'must_change_password' => false]);
    Employee::factory()->for($user)->create(['account_role' => 'hrstaff']);

    return $user;
}

function persistentImportFile(string $username): UploadedFile
{
    $book = new Spreadsheet;
    $data = ['Ana', 'Cruz', '', '09123456789', $username.'@example.test',
        app(BulkEmployeeImportService::class)->divisions()[0], 'Clerk', 'Regular', '2026-01-31', $username, ''];
    $sheet = $book->getActiveSheet();
    foreach ([array_values(EmployeeImportSheetReader::LABELS), $data] as $line => $cells) {
        foreach ($cells as $column => $value) {
            $sheet->setCellValueExplicit([$column + 1, $line + 1], $value, DataType::TYPE_STRING);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'persistent-import-');
    try {
        (new Xlsx($book))->save($path);

        return UploadedFile::fake()->createWithContent($username.'.xlsx', file_get_contents($path));
    } finally {
        @unlink($path);
        $book->disconnectWorksheets();
    }
}

it('resumes checked edits after time passes and the login session changes', function () {
    $actor = persistentImportActor();
    $this->actingAs($actor);
    $preview = $this->post(route('employees.bulk.preview'), ['file' => persistentImportFile('persist.ana')])->assertOk();
    $this->post(route('employees.bulk.review'), [
        'token' => $preview->viewData('token'), 'edits' => json_encode([2 => ['position' => 'Updated Clerk']]),
    ])->assertOk();
    $draft = EmployeeImportDraft::where('user_id', $actor->id)->firstOrFail();
    expect($draft->getRawOriginal('payload'))->not->toContain('persist.ana@example.test');
    $this->travel(3)->days();
    session()->flush();
    $this->actingAs($actor);
    $resumed = $this->get(route('employees.bulk.index'))->assertOk();
    expect($resumed->viewData('rows')[0]['data']['position'])->toBe('Updated Clerk');
    expect($resumed->viewData('currentFilename'))->toBe('persist.ana.xlsx');
    $resumed->assertSee('id="bulk-upload-form"', false)->assertDontSee('30 minutes');
    $this->post(route('employees.bulk.store'), ['token' => $resumed->viewData('token')])->assertOk();
    expect(EmployeeImportDraft::where('user_id', $actor->id)->exists())->toBeFalse();
});

it('replaces the old table and invalidates its confirmation when a new file is uploaded', function () {
    $this->actingAs(persistentImportActor());
    $first = $this->post(route('employees.bulk.preview'), ['file' => persistentImportFile('old.ana')])->assertOk();
    $second = $this->post(route('employees.bulk.preview'), ['file' => persistentImportFile('new.ana')])->assertOk();
    expect($second->viewData('rows'))->toHaveCount(1);
    expect($second->viewData('rows')[0]['data']['hris_username'])->toBe('new.ana');
    expect($second->viewData('currentFilename'))->toBe('new.ana.xlsx');
    $second->assertSee('id="bulk-upload-form"', false);
    $this->post(route('employees.bulk.store'), ['token' => $first->viewData('token')])->assertSessionHasErrors('file');
    expect(User::where('email', 'old.ana@dmw.gov.ph')->exists())->toBeFalse();
    $this->post(route('employees.bulk.store'), ['token' => $second->viewData('token')])->assertOk();
    expect(User::where('email', 'new.ana@dmw.gov.ph')->exists())->toBeTrue();
});

it('cancels the old draft even if the replacement file is unreadable', function () {
    $actor = persistentImportActor();
    $this->actingAs($actor);
    $first = $this->post(route('employees.bulk.preview'), ['file' => persistentImportFile('old.ana')])->assertOk();
    $this->post(route('employees.bulk.preview'), ['file' => UploadedFile::fake()->createWithContent('bad.pdf', 'bad')])
        ->assertRedirect(route('employees.bulk.index'))->assertSessionHasErrors('file');
    expect(EmployeeImportDraft::where('user_id', $actor->id)->exists())->toBeFalse();
    $this->post(route('employees.bulk.store'), ['token' => $first->viewData('token')])->assertSessionHasErrors('file');
    expect(User::where('email', 'old.ana@dmw.gov.ph')->exists())->toBeFalse();
});

it('does not expose another HR accounts saved import table', function () {
    $first = persistentImportActor();
    $this->actingAs($first)->post(route('employees.bulk.preview'), ['file' => persistentImportFile('private.ana')])->assertOk();
    $this->actingAs(persistentImportActor())->get(route('employees.bulk.index'))
        ->assertOk()->assertDontSee('private.ana')->assertSee('Upload employee list');
});
