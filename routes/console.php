<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/*
|--------------------------------------------------------------------------
| Payment recovery schedule
|--------------------------------------------------------------------------
|
| Paystack can take a payment while the buyer closes the browser before the
| callback runs, or while a webhook is missed. This command re-checks every
| unfinished reference directly against Paystack and issues any missing QR.
|
| It only runs if the server's cron/scheduler is configured. See
| docs/admin-payments.md for the required cron entry.
|
*/
Schedule::command('payments:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
