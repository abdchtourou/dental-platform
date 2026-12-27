<?php

use Illuminate\Foundation\Inspiring;
use App\Models\Booking;
use App\Models\IdempotencyKey;
use App\Services\Booking\BookingService;
use App\Services\Admin\BatchLifecycleService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Idempotency keys only matter for retries; keep one day.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily();

// Delete expired export files and secrets no batch needs any more.
Artisan::command('cards:purge-files', function (BatchLifecycleService $lifecycle) {
    $result = $lifecycle->purgeFiles();
    $this->info("Deleted {$result['exports_deleted']} expired export file(s), {$result['secrets_deleted']} orphaned secrets file(s).");
})->purpose('Delete expired card export files and orphaned secrets files');

Schedule::command('cards:purge-files')->everyMinute();

// Pending bookings past their 48 hours. Seat and "active booking" rules already ignore them
// from that instant (Booking::scopeHoldingSeat); this job writes status = expired, syncs the
// task and course, and fires BookingExpired. Safe to run twice at once (row locks + re-check).
Artisan::command('bookings:expire', function (BookingService $bookings) {
    $expired = 0;
    Booking::query()
        ->where('status', Booking::PENDING)
        ->where('expires_at', '<=', now())
        ->select('id')
        ->chunkById(200, function ($chunk) use ($bookings, &$expired) {
            foreach ($chunk as $row) {
                $expired += $bookings->expire($row->id) ? 1 : 0;
            }
        });
    $this->info("Expired {$expired} booking(s).");
})->purpose('Mark pending bookings past expires_at as expired');

Schedule::command('bookings:expire')->everyMinute()->withoutOverlapping();

// Waiting list (docs/waitlist_rules.md): ends offers after their 24 hours, takes back offers of seats that
// are gone, and offers free seats. Bookings and task changes already do the last part at once.
Artisan::command('waitlist:run', function (WaitlistService $waitlist) {
    $done = $waitlist->run();
    $this->info("Lapsed {$done['lapsed']}, withdrawn {$done['withdrawn']}.");
})->purpose('End, withdraw and make waiting-list offers');

Schedule::command('waitlist:run')->everyMinute()->withoutOverlapping();

// Expired bearer tokens are already refused; this only keeps the table small.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();

// OpenAPI document for the apps (local/dev: needs the dev dependency dedoc/scramble).
Artisan::command('api:spec {--path=docs/openapi.json}', function () {
    if (! \App\Support\ApiSpec::available()) {
        $this->error('dedoc/scramble is not installed (dev dependency).');

        return 1;
    }
    $spec = \App\Support\ApiSpec::generate();
    file_put_contents(base_path($this->option('path')), json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    $this->info('Wrote '.$this->option('path').' ('.count($spec['paths']).' paths).');
})->purpose('Export the OpenAPI 3.1 document to docs/openapi.json');
