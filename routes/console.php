<?php

use App\Services\NotificationService;
use Illuminate\Support\Facades\Schedule;

Schedule::command('jhutledger:expire-overdue')->everyFiveMinutes()->withoutOverlapping(10);

Schedule::call(fn () => app(NotificationService::class)->retryPending())
    ->name('retry-in-app-notifications')->everyMinute()->withoutOverlapping(5);
