<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('memberships:expire')
    ->dailyAt('00:05')
    ->withoutOverlapping();

// SMS expiry reminders are paused; uncomment to resume sending.
// Schedule::command('memberships:send-expiry-reminders')
//     ->dailyAt('09:00')
//     ->withoutOverlapping();
