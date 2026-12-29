<?php

use App\Services\NotificationService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(NotificationService::class)->retryPending())
    ->name('retry-in-app-notifications')->everyMinute()->withoutOverlapping(5);
