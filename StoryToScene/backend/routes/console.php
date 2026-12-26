<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:expire-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('subscriptions:sync-expired')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('credits:reconcile-expired')
    ->everyTenMinutes()
    ->withoutOverlapping();
