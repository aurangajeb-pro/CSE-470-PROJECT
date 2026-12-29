<?php

namespace App\Providers;

use App\Models\Batch;
use App\Models\BusinessVerification;
use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Payment;
use App\Models\QualityInspection;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Rfq;
use App\Policies\BatchPolicy;
use App\Policies\BusinessVerificationPolicy;
use App\Policies\ConversationPolicy;
use App\Policies\DisputePolicy;
use App\Policies\ListingPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\QualityInspectionPolicy;
use App\Policies\RefundPolicy;
use App\Policies\ReturnRequestPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\RfqPolicy;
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
        Gate::policy(Batch::class, BatchPolicy::class);
        Gate::policy(Listing::class, ListingPolicy::class);
        Gate::policy(Rfq::class, RfqPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(ReturnRequest::class, ReturnRequestPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Refund::class, RefundPolicy::class);
        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(Dispute::class, DisputePolicy::class);
        Gate::policy(BusinessVerification::class, BusinessVerificationPolicy::class);
        Gate::policy(QualityInspection::class, QualityInspectionPolicy::class);
    }
}
