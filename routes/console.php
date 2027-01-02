<?php

use App\Models\DndReportExportJob;
use App\Services\BrowserPush;
use App\Services\DatabaseResetService;
use App\Services\Dnd\DndFileRequestInbox;
use App\Services\Dnd\LeaseReminders;
use App\Services\PermitsLicenses\PermitReminderDispatcher;
use App\Services\SalesSupport\LtoExpiryReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('database-reset:retry-cleanup {resetId}', function (DatabaseResetService $reset): int {
    try {
        if ($reset->retryCleanup($this->argument('resetId'))) {
            $this->info('File cleanup is complete for this reset.');

            return 0;
        }
    } catch (Throwable $exception) {
        Log::error('Database reset cleanup could not run.', ['exception_type' => $exception::class]);
    }

    $this->error('Cleanup is incomplete or the reset ID has no committed audit entry.');

    return 1;
})->purpose('Retry file cleanup for one committed database reset');

Artisan::command('compliance:dispatch-permit-reminders', function (PermitReminderDispatcher $dispatcher): int {
    $result = $dispatcher->dispatch();
    $this->info("Dispatched {$result['dispatched']} permit reminder(s) to {$result['recipients']} recipient(s).");

    return 0;
})->purpose('Dispatch deduplicated Permits & Licenses expiry reminder notifications');

Schedule::command('compliance:dispatch-permit-reminders')
    ->dailyAt('08:00')
    ->timezone(config('compliance.sla.timezone', 'Asia/Manila'));

Artisan::command('compliance:dispatch-lease-reminders', function (LeaseReminders $reminders) {
    $this->info('Lease reminders sent: '.$reminders->dispatch());
})->purpose('Notify the responsible DND officer of approaching lease expiry');

Schedule::command('compliance:dispatch-lease-reminders')
    ->dailyAt('08:00')
    ->timezone(config('compliance.sla.timezone', 'Asia/Manila'));

Artisan::command('compliance:dispatch-lto-reminders', function (LtoExpiryReminders $reminders): void {
    $this->info('LTO reminders sent: '.$reminders->dispatch());
})->purpose('Notify Sales Support of LTO accreditation expiry');

Schedule::command('compliance:dispatch-lto-reminders')
    ->dailyAt('08:00')->timezone(config('compliance.sla.timezone', 'Asia/Manila'))->withoutOverlapping();

Artisan::command('compliance:reconcile-dnd-file-requests', function (DndFileRequestInbox $requests): void {
    $requests->reconcileAll();
})->purpose('Repair department inboxes after account changes or missing files');

Schedule::command('compliance:reconcile-dnd-file-requests')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('notifications:dispatch-desktop', function (BrowserPush $push, DndFileRequestInbox $requests): void {
    $sent = Cache::lock('gateway-desktop-push-dispatch', 900)->get(fn () => $push->dispatch($requests));
    if ($sent !== false) {
        $this->info('Desktop alerts sent: '.$sent);
    }
})->purpose('Deliver unread Gateway notifications to opted-in browsers');

Schedule::command('notifications:dispatch-desktop')->everyMinute()->withoutOverlapping()
    ->when(fn () => BrowserPush::configured());

Artisan::command('compliance:prune-dnd-report-exports', function (): int {
    $disk = Storage::disk('local');
    $expired = DndReportExportJob::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->get();

    $deleted = 0;
    foreach ($expired as $job) {
        if (filled($job->file_path) && $disk->exists($job->file_path)) {
            $disk->delete($job->file_path);
        }
        $job->delete();
        $deleted++;
    }

    $this->info("Pruned {$deleted} expired DND report export(s).");

    return 0;
})->purpose('Prune expired DND report export files and job records');

Schedule::command('compliance:prune-dnd-report-exports')
    ->dailyAt('02:30')
    ->timezone(config('compliance.sla.timezone', 'Asia/Manila'))
    ->withoutOverlapping();
