<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QualityController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\RfqController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SmallLotController;
use App\Http\Controllers\SupervisedSettlementController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\RecirculationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/marketplace/small-lots', [SmallLotController::class, 'index'])->name('small-lots.index');
Route::get('/marketplace/small-lots/{listing}', [SmallLotController::class, 'show'])->name('small-lots.show');

Route::middleware(['auth', 'active.user', 'auth.session'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // F16: Quality classification and inspection history
    Route::get('/quality/batches/{batch}', [QualityController::class, 'show'])->name('quality.show');
    Route::post('/quality/batches/{batch}', [QualityController::class, 'store'])
        ->middleware('role:supplier,admin')
        ->name('quality.store');

    // F14: Optional business identity verification
    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::post('/verification', [VerificationController::class, 'store'])
        ->middleware('role:supplier,bulk_buyer')
        ->name('verification.store');
    Route::get('/verification/{verification}/document', [VerificationController::class, 'downloadDocument'])
        ->name('verification.document');
    Route::post('/admin/verification/{verification}/review', [VerificationController::class, 'review'])
        ->middleware('role:admin')
        ->name('verification.review');

    Route::middleware('role:admin')->group(function (): void {
        Route::post('/admin/orders/{order}/verified-payment', [SupervisedSettlementController::class, 'payment'])->name('orders.verified-payment');
        Route::get('/admin/payments/{payment}/evidence', [SupervisedSettlementController::class, 'paymentEvidence'])->name('payments.evidence');
        Route::post('/admin/payments/{payment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
        Route::post('/admin/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
        Route::post('/admin/refunds/{refund}/complete', [RefundController::class, 'complete'])->name('refunds.complete');
        Route::post('/admin/refunds/{refund}/reject', [RefundController::class, 'reject'])->name('refunds.reject');
        Route::post('/admin/payments/{payment}/reissue-refund', [RefundController::class, 'reissue'])->name('refunds.reissue');
        Route::post('/admin/shipments/{shipment}/shortage', [ShipmentController::class, 'settleShortage'])->name('shipments.settle-shortage');
        Route::get('/admin/shipments/{shipment}/shortage/evidence', [ShipmentController::class, 'shortageEvidence'])->name('shipments.shortage-evidence');
        Route::post('/admin/orders/{order}/close-remainder', [SupervisedSettlementController::class, 'close'])->name('orders.close-remainder');
        Route::get('/admin/orders/{order}/remainder-evidence', [SupervisedSettlementController::class, 'closureEvidence'])->name('orders.remainder-evidence');
        Route::get('/admin/accounts', [AdminController::class, 'accounts'])->name('admin.accounts');
        Route::post('/admin/accounts/{user}/status', [AdminController::class, 'updateAccountStatus'])->name('admin.accounts.status');
        Route::post('/admin/accounts/{user}/roles', [AdminController::class, 'updateRoles'])->name('admin.accounts.roles');
    });

    Route::get('/rfqs', [RfqController::class, 'index'])->name('rfqs.index');
    Route::get('/rfqs/{rfq}', [RfqController::class, 'show'])->name('rfqs.show');
    Route::post('/rfqs', [RfqController::class, 'store'])->middleware('role:bulk_buyer')->name('rfqs.store');
    Route::post('/rfqs/{rfq}/cancel', [RfqController::class, 'cancel'])->name('rfqs.cancel');

    Route::get('/quotations/compare', [QuotationController::class, 'compare'])
        ->middleware('role:bulk_buyer')
        ->name('quotations.compare');
    Route::post('/rfqs/{rfq}/revise', [QuotationController::class, 'revise'])->name('quotations.revise');
    Route::post('/quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
    Route::post('/quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
    Route::post('/quotations/{quotation}/checkout', [QuotationController::class, 'checkout'])
        ->middleware('role:bulk_buyer')->name('quotations.checkout');
    Route::post('/marketplace/small-lots/checkout', [SmallLotController::class, 'checkout'])
        ->middleware('role:small_lot_buyer')->name('small-lots.checkout');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::get('/orders/{order}/invoice', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    Route::get('/ledger', [LedgerController::class, 'index'])->name('ledger.index');
    Route::get('/orders/{order}/shipments', [ShipmentController::class, 'show'])->name('shipments.show');
    Route::post('/orders/{order}/shipments/plan', [ShipmentController::class, 'plan'])->name('shipments.plan');
    Route::post('/shipments/{shipment}/dispatch', [ShipmentController::class, 'dispatch'])->name('shipments.dispatch');
    Route::post('/shipments/{shipment}/in-transit', [ShipmentController::class, 'markInTransit'])->name('shipments.in-transit');
    Route::post('/shipments/{shipment}/deliver', [ShipmentController::class, 'markDelivered'])->name('shipments.deliver');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/start-processing', [OrderController::class, 'startProcessing'])->name('orders.start-processing');
    Route::post('/orders/{order}/dispatch', [OrderController::class, 'markDispatched'])->name('orders.dispatch');
    Route::post('/orders/{order}/deliver', [OrderController::class, 'markDelivered'])->name('orders.deliver');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->name('orders.complete');
    Route::post('/orders/{order}/repeat', [OrderController::class, 'repeat'])->name('orders.repeat');
    Route::post('/orders/{order}/returns', [ReturnController::class, 'store'])->name('returns.store');
    Route::post('/returns/{returnRequest}/review', [ReturnController::class, 'review'])->name('returns.review');
    Route::post('/returns/{returnRequest}/receive', [ReturnController::class, 'receive'])->name('returns.receive');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/listing/{listing}', [MessageController::class, 'startForListing'])->name('messages.start-listing');
    Route::post('/messages/order/{order}', [MessageController::class, 'startForOrder'])->name('messages.start-order');
    Route::post('/messages/{conversation}', [MessageController::class, 'send'])->name('messages.send');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});

// F19: Ratings and reviews
Route::middleware(['auth', 'active.user', 'auth.session'])->group(function (): void {
    Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('/reviews', [ReviewController::class, 'store'])->name('reviews.store');
    Route::post('/admin/reviews/{review}/moderate', [ReviewController::class, 'moderate'])
        ->middleware('role:admin')
        ->name('reviews.moderate');
});

// F20: Order disputes
Route::middleware(['auth', 'active.user', 'auth.session'])->group(function (): void {
    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->name('disputes.show');
    Route::post('/disputes', [DisputeController::class, 'store'])->name('disputes.store');
    Route::post('/disputes/{dispute}/updates', [DisputeController::class, 'addUpdate'])->name('disputes.update');
});

// F14: Operational exceptions
Route::middleware(['auth', 'active.user', 'auth.session', 'role:admin'])->group(function (): void {
    Route::get('/admin/exceptions', [AdminController::class, 'exceptions'])->name('admin.exceptions');
});

// F13: Textile recirculation analytics
Route::middleware(['auth', 'active.user', 'auth.session', 'role:supplier,admin'])->group(function (): void {
    Route::get('/analytics/recirculation', [RecirculationController::class, 'index'])->name('analytics.recirculation');
});
