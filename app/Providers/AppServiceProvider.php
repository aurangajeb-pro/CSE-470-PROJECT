<?php

namespace App\Providers;

use App\Models\BusinessVerification;
use App\Models\QualityInspection;
use App\Policies\BusinessVerificationPolicy;
use App\Policies\QualityInspectionPolicy;
use App\Models\Review;
use App\Policies\ReviewPolicy;
use App\Models\Dispute;
use App\Policies\DisputePolicy;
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
        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(Dispute::class, DisputePolicy::class);
        Gate::policy(BusinessVerification::class, BusinessVerificationPolicy::class);
    }
}
