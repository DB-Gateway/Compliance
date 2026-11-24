<?php

use App\Services\DatabaseResetService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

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
