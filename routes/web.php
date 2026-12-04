<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ActivityVisitController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CtoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DtrController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LeaveApplicationController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\LocatorSlipController;
use App\Http\Controllers\MyCtoController;
use App\Http\Controllers\MyLeaveController;
use App\Http\Controllers\NotificationRedirectController;
use App\Http\Controllers\PdsController;
use App\Http\Controllers\PdsSectionReviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalnController;
use App\Http\Controllers\TravelOrderController;
use App\Http\Controllers\UtilityController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/locator-slips/{locatorSlip}/scan', [LocatorSlipController::class, 'scan'])->name('locator-slips.scan')->middleware('signed');

Route::middleware(['auth', 'account.active', 'password.changed'])->group(function () {
    Route::get('/personal-information', [EmployeeController::class, 'myRecord'])->name('personal-information.show');
    Route::get('/personal-information/edit', [EmployeeController::class, 'editMyRecord'])->name('personal-information.edit');
    Route::patch('/personal-information', [EmployeeController::class, 'updateMyRecord'])->name('personal-information.update');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'account.active', 'password.changed'])
    ->name('dashboard');

Route::get('/dashboard/leave-calendar', [DashboardController::class, 'leaveCalendar'])
    ->middleware(['auth', 'verified', 'account.active', 'password.changed'])
    ->name('dashboard.leave-calendar');

Route::middleware(['auth', 'account.active', 'approved', 'password.changed'])->group(function () {
    Route::get('supporting-documents/open', \App\Http\Controllers\SupportingDocumentController::class)->name('supporting-documents.open');
    Route::post('activity-visits/start', [ActivityVisitController::class, 'start'])->name('activity-visits.start');
    Route::post('activity-visits/end', [ActivityVisitController::class, 'end'])->name('activity-visits.end');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/employees/{employee}/profile-picture', [EmployeeController::class, 'uploadProfilePicture'])->name('employees.profile-picture');
    Route::post('/employees/{employee}/e-signature', [EmployeeController::class, 'uploadESignature'])->name('employees.e-signature');
    Route::delete('/employees/{employee}/e-signature', [EmployeeController::class, 'destroyESignature'])->name('employees.e-signature.destroy');
    Route::get('/notifications/{notification}/open', NotificationRedirectController::class)->name('notifications.open');

    Route::get('/locator-slips', [LocatorSlipController::class, 'index'])->name('locator-slips.index');
    Route::get('/locator-slips/create', [LocatorSlipController::class, 'create'])->name('locator-slips.create');
    Route::post('/locator-slips', [LocatorSlipController::class, 'store'])->name('locator-slips.store');

    Route::patch('employees/{employee}/restore', [EmployeeController::class, 'restore'])->name('employees.restore')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::delete('employees/{employee}/force-delete', [EmployeeController::class, 'forceDelete'])->name('employees.force-delete')->middleware('role:ADMIN');
    Route::get('employees/filter', [EmployeeController::class, 'filter'])->name('employees.filter')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::post('employees/{employee}/leave-credit-adjustments', [EmployeeController::class, 'storeLeaveCreditAdjustment'])->name('employees.leave-credit-adjustments.store')->middleware('role:ADMIN,HRSTAFF');
    Route::post('employees/{employee}/cto-credits', [EmployeeController::class, 'storeCtoCredit'])->name('employees.cto-credits.store')->middleware('role:ADMIN,HRSTAFF');
    Route::get('employees/{employee}/leave-credit-history', [\App\Http\Controllers\CreditHistoryController::class, 'leave'])->name('employees.leave-credit-history')->middleware('role:ADMIN,HRSTAFF');
    Route::get('employees/{employee}/coc-credit-history', [\App\Http\Controllers\CreditHistoryController::class, 'employeeCoc'])->name('employees.coc-credit-history')->middleware('role:ADMIN,HRSTAFF');
    Route::get('my-coc-credit-history', [\App\Http\Controllers\CreditHistoryController::class, 'myCoc'])->name('my-cto.credit-history');
    Route::middleware('role:EMPLOYEE')->group(function () {
        Route::get('/core-time', [\App\Http\Controllers\CoreTimeRequestController::class, 'index'])->name('core-time.index');
        Route::post('/core-time', [\App\Http\Controllers\CoreTimeRequestController::class, 'store'])->name('core-time.store');
        Route::get('/core-time/{coreTimeRequest}', [\App\Http\Controllers\CoreTimeRequestController::class, 'show'])->name('core-time.show');
        Route::put('/core-time/{coreTimeRequest}', [\App\Http\Controllers\CoreTimeRequestController::class, 'update'])->name('core-time.update');
    });
    Route::middleware('role:ADMIN,HRSTAFF')->group(function () {
        Route::get('/hr/documents', [\App\Http\Controllers\DocumentRequestController::class, 'index'])->name('hr.documents.index');
        Route::get('/hr/saln', [\App\Http\Controllers\DocumentRequestController::class, 'salnIndex'])->name('hr.saln.index');
        Route::get('/hr/core-time', [\App\Http\Controllers\CoreTimeRequestController::class, 'manageIndex'])->name('hr.core-time.index');
        Route::get('/hr/core-time/{coreTimeRequest}', [\App\Http\Controllers\CoreTimeRequestController::class, 'manageShow'])->name('hr.core-time.show');
        Route::patch('/hr/core-time/{coreTimeRequest}', [\App\Http\Controllers\CoreTimeRequestController::class, 'review'])->name('hr.core-time.review');
    });
    Route::patch('employees/{employee}/core-time', [EmployeeController::class, 'updateCoreTime'])->name('employees.core-time.update')->middleware('role:ADMIN,HRSTAFF');
    Route::get('employees/retirements/create', [EmployeeController::class, 'createRetirement'])->name('employees.retirements.create')->middleware('role:ADMIN,HRSTAFF');
    Route::post('employees/retirements', [EmployeeController::class, 'storeRetirement'])->name('employees.retirements.store')->middleware('role:ADMIN,HRSTAFF');
    Route::delete('employees/retirements/{retirementRecord}', [EmployeeController::class, 'destroyRetirement'])->name('employees.retirements.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::prefix('employees/bulk-import')->name('employees.bulk.')->middleware('role:ADMIN,HRSTAFF')->group(function () {
        Route::get('/', [\App\Http\Controllers\BulkEmployeeImportController::class, 'index'])->name('index');
        Route::get('/template', [\App\Http\Controllers\BulkEmployeeImportController::class, 'template'])->name('template');
        Route::post('/preview', [\App\Http\Controllers\BulkEmployeeImportController::class, 'preview'])->name('preview')->middleware('throttle:10,1')->block(120, 10);
        Route::post('/map', [\App\Http\Controllers\BulkEmployeeImportController::class, 'map'])->name('map')->block(120, 10);
        Route::post('/review', [\App\Http\Controllers\BulkEmployeeImportController::class, 'review'])->name('review')->block(120, 10);
        Route::post('/confirm', [\App\Http\Controllers\BulkEmployeeImportController::class, 'store'])->name('store')->block(120, 10);
    });
    Route::resource('employees', EmployeeController::class)->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');

    Route::get('reports/print', [ReportController::class, 'print'])->name('reports.print')->middleware('role:ADMIN,HRSTAFF');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index')->middleware('role:ADMIN,HRSTAFF');

    // Audit Log Routes
    Route::get('audit-logs/login', [AuditLogController::class, 'login'])->name('audit-logs.login')->middleware('role:ADMIN,HRSTAFF');
    Route::get('audit-logs/activity', [AuditLogController::class, 'activity'])->name('audit-logs.activity')->middleware('role:ADMIN,HRSTAFF');
    Route::middleware('role:CHIEF,REGIONALDIRECTOR,RECORDOFFICER')->group(function () {
        Route::get('my-archive', [\App\Http\Controllers\PersonalArchiveController::class, 'index'])->name('personal-archive.index');
        Route::post('my-archive/{category}/{record}', [\App\Http\Controllers\PersonalArchiveController::class, 'store'])->name('personal-archive.store')->whereNumber('record');
        Route::delete('my-archive/{category}/{record}', [\App\Http\Controllers\PersonalArchiveController::class, 'restore'])->name('personal-archive.restore')->whereNumber('record');
    });
    Route::get('archive', [\App\Http\Controllers\ArchiveController::class, 'index'])->name('archive.index')->middleware('role:ADMIN,HRSTAFF');
    Route::patch('archive/{category}/{record}/restore', [\App\Http\Controllers\ArchiveController::class, 'restore'])->name('archive.restore')->middleware('role:ADMIN,HRSTAFF')->whereNumber('record');
    Route::get('archive/retention', [\App\Http\Controllers\ArchiveController::class, 'retention'])->name('archive.retention')->middleware('role:ADMIN');
    Route::patch('archive/{category}/{record}/retention', [\App\Http\Controllers\ArchiveController::class, 'updateRetention'])->name('archive.retention.update')->middleware('role:ADMIN')->whereNumber('record');
    Route::delete('archive/{category}/{record}/dispose', [\App\Http\Controllers\ArchiveController::class, 'dispose'])->name('archive.retention.dispose')->middleware('role:ADMIN')->whereNumber('record');

    // System Backup Routes (Admin-only)
    Route::middleware('role:ADMIN')->prefix('backups')->name('backups.')->group(function () {
        Route::get('/', [\App\Http\Controllers\BackupController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\BackupController::class, 'store'])->name('store');
        Route::get('/{backup}/download', [\App\Http\Controllers\BackupController::class, 'download'])->name('download')->whereNumber('backup');
        Route::post('/{backup}/verify', [\App\Http\Controllers\BackupController::class, 'verify'])->name('verify')->whereNumber('backup');
        Route::delete('/{backup}', [\App\Http\Controllers\BackupController::class, 'destroy'])->name('destroy')->whereNumber('backup');
    });

    Route::resource('leave-types', LeaveTypeController::class)->middleware('role:ADMIN,HRSTAFF');
    Route::resource('holidays', HolidayController::class)->middleware('role:ADMIN,HRSTAFF');

    Route::get('/kiosk-devices', [\App\Http\Controllers\KioskDeviceController::class, 'index'])->name('kiosk-devices.index')->middleware('role:ADMIN,HRSTAFF');
    Route::post('/kiosk-devices', [\App\Http\Controllers\KioskDeviceController::class, 'store'])->name('kiosk-devices.store')->middleware(['role:ADMIN,HRSTAFF','throttle:10,1']);
    Route::post('/kiosk-devices/sync-all', [\App\Http\Controllers\KioskDeviceController::class, 'syncAll'])->name('kiosk-devices.sync-all')->middleware('role:ADMIN,HRSTAFF');
    Route::post('/kiosk-devices/{device}/sync', [\App\Http\Controllers\KioskDeviceController::class, 'sync'])->name('kiosk-devices.sync')->middleware('role:ADMIN,HRSTAFF')->whereNumber('device');
    Route::post('/kiosk-devices/{device}/revoke', [\App\Http\Controllers\KioskDeviceController::class, 'revoke'])->name('kiosk-devices.revoke')->middleware('role:ADMIN,HRSTAFF')->whereNumber('device');
    Route::delete('/kiosk-devices/{device}', [\App\Http\Controllers\KioskDeviceController::class, 'destroy'])->name('kiosk-devices.destroy')->middleware('role:ADMIN,HRSTAFF')->whereNumber('device');

    Route::get('/utilities', [UtilityController::class, 'index'])->name('utilities.index')->middleware('role:ADMIN,HRSTAFF');
    Route::post('/utilities/monetization', [UtilityController::class, 'saveMonetizationSettings'])->name('utilities.monetization.update')->middleware('role:ADMIN,HRSTAFF');
    Route::delete('/utilities/salary-rates/{salaryRate}', [UtilityController::class, 'destroySalaryRate'])->name('utilities.salary-rates.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::middleware('role:ADMIN,HRSTAFF')->prefix('utilities/salary-rates/import')->name('utilities.salary-rates.import.')->group(function () {
        Route::post('/preview', [\App\Http\Controllers\SalaryRateImportController::class, 'preview'])->name('preview');
        Route::get('/', [\App\Http\Controllers\SalaryRateImportController::class, 'show'])->name('show');
        Route::post('/review', [\App\Http\Controllers\SalaryRateImportController::class, 'review'])->name('review');
        Route::delete('/preview', [\App\Http\Controllers\SalaryRateImportController::class, 'cancel'])->name('cancel');
    });
    Route::post('/utilities/salary-rates', [UtilityController::class, 'saveSalaryRate'])->name('utilities.salary-rates.store')->middleware('role:ADMIN,HRSTAFF');
    Route::put('/utilities/salary-rates/{salaryRate}', [UtilityController::class, 'saveSalaryRate'])->name('utilities.salary-rates.update')->middleware('role:ADMIN,HRSTAFF');
    Route::post('/utilities/options', [UtilityController::class, 'storeOption'])->name('utilities.options.store')->middleware('role:ADMIN,HRSTAFF');
    Route::put('/utilities/options/{utilityOption}', [UtilityController::class, 'updateOption'])->name('utilities.options.update')->middleware('role:ADMIN,HRSTAFF');
    Route::delete('/utilities/options/{utilityOption}', [UtilityController::class, 'destroyOption'])->name('utilities.options.destroy')->middleware('role:ADMIN,HRSTAFF');

    Route::resource('leaves', MyLeaveController::class);
    Route::get('leaves/{leaf}/print', [MyLeaveController::class, 'print'])->name('leaves.print');
    Route::get('leave-applications/filter', [LeaveApplicationController::class, 'filter'])->name('leave-applications.filter')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('leave-applications/all/filter', [LeaveApplicationController::class, 'allFilter'])->name('leave-applications.all.filter')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('leave-applications/all', [LeaveApplicationController::class, 'all'])->name('leave-applications.all')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('leave-applications/{leaveApplication}/print', [LeaveApplicationController::class, 'print'])->name('leave-applications.print')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::delete('leave-applications/{leaveApplication}', [LeaveApplicationController::class, 'destroy'])->name('leave-applications.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::resource('leave-applications', LeaveApplicationController::class)->only(['index', 'update', 'show'])->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');

    Route::get('/pds', [PdsController::class, 'edit'])->name('pds.index');
    Route::get('/pds/download', [PdsController::class, 'download'])->name('pds.download');
    Route::get('/pds/download-excel', [PdsController::class, 'downloadExcel'])->name('pds.download-excel');
    Route::get('/pds/print', [PdsController::class, 'print'])->name('pds.print');
    Route::get('/pds/print-clean', [PdsController::class, 'printClean'])->name('pds.print-clean');
    Route::get('/pds/edit', [PdsController::class, 'edit'])->name('pds.edit');
    Route::put('/pds', [PdsController::class, 'update'])->name('pds.update');
    Route::get('/employees/{employee}/pds/download', [PdsController::class, 'downloadForHr'])->name('employees.pds.download')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::get('/employees/{employee}/pds/print', [PdsController::class, 'printForHr'])->name('employees.pds.print')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::get('/employees/{employee}/pds', [PdsController::class, 'showForHr'])->name('employees.pds.show')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::delete('/employees/{employee}/pds/{year}', [PdsController::class, 'archiveYear'])->name('employees.pds.archive')->middleware('role:ADMIN,HRSTAFF')->whereNumber('year');

    Route::get('/view-announcements', [AnnouncementController::class, 'userIndex'])->name('announcements.view');
    Route::get('/announcements/filter', [AnnouncementController::class, 'filter'])->name('announcements.filter')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('/announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])->name('announcements.attachment');
    Route::resource('announcements', AnnouncementController::class)->except(['show'])->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::resource('announcements', AnnouncementController::class)->only(['show']);

    Route::get('my-dtr/print', [DtrController::class, 'printMyDtr'])->name('my-dtr.print');
    Route::get('my-dtr', [DtrController::class, 'myDtr'])->name('my-dtr.index');
    Route::get('dtr/employees/{employee}/print', [DtrController::class, 'printEmployeeDtr'])->name('dtr.employee.print')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('dtr/employees/{employee}', [DtrController::class, 'employeeDtr'])->name('dtr.employee')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('my-cto', [MyCtoController::class, 'index'])->name('my-cto.index');
    Route::get('my-cto/create', [MyCtoController::class, 'create'])->name('my-cto.create');
    Route::get('my-cto/overtime-details', [MyCtoController::class, 'overtimeDetails'])->name('my-cto.overtime-details');
    Route::post('my-cto', [MyCtoController::class, 'store'])->name('my-cto.store');
    Route::get('my-cto/{ctoRequest}/edit', [MyCtoController::class, 'edit'])->name('my-cto.edit');
    Route::put('my-cto/{ctoRequest}', [MyCtoController::class, 'update'])->name('my-cto.update');
    Route::get('my-cto/{ctoRequest}/print', [MyCtoController::class, 'print'])->name('my-cto.print');
    Route::get('my-cto/{ctoRequest}', [MyCtoController::class, 'show'])->name('my-cto.show');
    Route::resource('dtr', DtrController::class)->only(['index', 'show']);
    Route::post('/dtr/import', [DtrController::class, 'syncFromFile'])->name('dtr.import');

    Route::get('/hr/locator-slips', [LocatorSlipController::class, 'manageIndex'])->name('hr.locator-slips.index')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('/hr/locator-slips/all', [LocatorSlipController::class, 'allIndex'])->name('hr.locator-slips.all')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('/hr/locator-slips/pending', [LocatorSlipController::class, 'pendingIndex'])->name('hr.locator-slips.pending')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('/hr/locator-slips/{locatorSlip}', [LocatorSlipController::class, 'hrShow'])->name('hr.locator-slips.show')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::get('/locator-slips/{locatorSlip}/print', [LocatorSlipController::class, 'print'])->name('locator-slips.print');
    Route::get('/locator-slips/{locatorSlip}', [LocatorSlipController::class, 'show'])->name('locator-slips.show');
    Route::patch('/locator-slips/{locatorSlip}/approve', [LocatorSlipController::class, 'approve'])->name('locator-slips.approve')->middleware('role:CHIEF');
    Route::patch('/locator-slips/{locatorSlip}/reject', [LocatorSlipController::class, 'reject'])->name('locator-slips.reject')->middleware('role:CHIEF');
    Route::get('/locator-slips/{locatorSlip}/edit', [LocatorSlipController::class, 'edit'])->name('locator-slips.edit');
    Route::put('/locator-slips/{locatorSlip}', [LocatorSlipController::class, 'update'])->name('locator-slips.update');
    Route::delete('/hr/locator-slips/{locatorSlip}', [LocatorSlipController::class, 'destroy'])->name('hr.locator-slips.destroy')->middleware('role:ADMIN,HRSTAFF');

    Route::post('/employees/{employee}/pds-reviews', [PdsSectionReviewController::class, 'store'])->name('pds-reviews.store')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::post('/employees/{employee}/pds-reviews/approve-all', [PdsSectionReviewController::class, 'approveAll'])->name('pds-reviews.approve-all')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');
    Route::post('/employees/{employee}/pds-reviews/reject-all', [PdsSectionReviewController::class, 'rejectAll'])->name('pds-reviews.reject-all')->middleware('role:ADMIN,HRSTAFF,REGIONALDIRECTOR');

    Route::get('coc-entitlement', [\App\Http\Controllers\MyCtoController::class, 'quoteCoc'])->name('coc.quote');

    Route::get('leave-credit-history', [\App\Http\Controllers\MyLeaveController::class, 'creditHistory'])->name('leaves.credit-history');

    // SALN Routes
    Route::get('salns/{saln}/download', [SalnController::class, 'download'])->name('salns.download');
    Route::get('saln-print', [SalnController::class, 'printYear'])->name('salns.print-year');
    Route::patch('salns/{saln}/review', [SalnController::class, 'review'])->name('salns.review')->middleware('role:ADMIN,HRSTAFF');
    Route::delete('salns/{saln}', [SalnController::class, 'destroy'])->name('salns.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::resource('salns', SalnController::class)->except('destroy');

    // Travel Authority Routes
    Route::get('travel-orders/{travelOrder}/preview', [TravelOrderController::class, 'preview'])->name('travel-orders.preview');
    Route::get('travel-orders/{travelOrder}/print', [TravelOrderController::class, 'print'])->name('travel-orders.print');
    Route::get('travel-orders/{travelOrder}/acknowledgement-report', [TravelOrderController::class, 'acknowledgementReport'])->name('travel-orders.ar.show');
    Route::get('travel-orders/{travelOrder}/acknowledgement-report/file', [TravelOrderController::class, 'viewAcknowledgementReportFile'])->name('travel-orders.ar.file');
    Route::get('travel-orders/{travelOrder}/acknowledgement-report/print', [TravelOrderController::class, 'printAcknowledgementReport'])->name('travel-orders.ar.print');
    Route::resource('travel-orders', TravelOrderController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/travel-orders/{travelOrder}/tar', [TravelOrderController::class, 'submitTar'])->name('travel-orders.submit-tar');
    Route::patch('/travel-orders/{travelOrder}/tar/review', [TravelOrderController::class, 'reviewTar'])->name('travel-orders.tar.review')->middleware('role:CHIEF,REGIONALDIRECTOR');
    Route::get('/hr/travel-orders', [TravelOrderController::class, 'adminIndex'])->name('hr.travel-orders.index')->middleware('role:ADMIN,HRSTAFF,RECORDOFFICER,CHIEF,REGIONALDIRECTOR');
    Route::delete('/hr/travel-orders/{travelOrder}', [TravelOrderController::class, 'destroy'])->name('hr.travel-orders.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::put('/travel-orders/{travelOrder}/status', [TravelOrderController::class, 'updateStatus'])->name('travel-orders.update-status')->middleware('role:RECORDOFFICER,REGIONALDIRECTOR');

    // Compensatory Time-Off Routes
    Route::get('/hr/cto', [CtoController::class, 'adminIndex'])->name('hr.cto.index')->middleware('role:ADMIN,HRSTAFF,CHIEF,REGIONALDIRECTOR');
    Route::delete('/hr/cto/{ctoRequest}', [CtoController::class, 'destroy'])->name('hr.cto.destroy')->middleware('role:ADMIN,HRSTAFF');
    Route::put('/cto/{ctoRequest}/status', [CtoController::class, 'updateStatus'])->name('cto.update-status')->middleware('role:HRSTAFF,ADMIN,CHIEF,REGIONALDIRECTOR');
});

require __DIR__.'/auth.php';
