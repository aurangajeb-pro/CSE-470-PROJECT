<?php

namespace App\Providers;

use App\Models\QualityInspection;
use App\Policies\QualityInspectionPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(QualityInspection::class, QualityInspectionPolicy::class);
    }
}
