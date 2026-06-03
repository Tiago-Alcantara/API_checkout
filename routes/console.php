<?php

use App\Console\Commands\SimulatePaymentWebhook;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Simulate the payment gateway confirming pending orders every minute.
Schedule::command(SimulatePaymentWebhook::class)
    ->everyMinute()
    ->withoutOverlapping();
