<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reports:capture-snapshots --month='.now()->subMonth()->format('Y-m'))
    ->monthlyOn(1, '00:10')
    ->withoutOverlapping();

Schedule::command('activity:prune-visits')
    ->dailyAt('01:30')
    ->withoutOverlapping();

Schedule::command('system:backup --type=full --prune')
    ->dailyAt('02:00')
    ->withoutOverlapping();

Artisan::command('retirements:process-archive', function (\App\Services\RetirementLifecycleService $service) {
    $count = $service->processDueArchives();
    $this->info("Processed {$count} due retirement archive(s).");
})->purpose('Disable accounts and archive retired employees after the 7-day grace period');

Schedule::command('retirements:process-archive')
    ->hourly()
    ->withoutOverlapping();

Artisan::command('applications:expire-overdue', function (\App\Services\ApplicationExpirationService $service) {
    $count = $service->expireOverdue(true);
    $this->info("Expired {$count} overdue application(s).");
})->purpose('Mark overdue pending/returned Leave, CTO, Travel Authority, and Locator Slip requests as expired');

// Temporarily disabled: keep pending/returned applications pending until re-enabled.
// Schedule::command('applications:expire-overdue')
//     ->hourly()
//     ->withoutOverlapping();
