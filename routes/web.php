<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\QualityController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RfqController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'active.user', 'auth.session'])->group(function (): void {
    Route::view('/dashboard', 'dashboard')->name('dashboard');

    // F16: Quality classification and inspection history
    Route::get('/quality/batches/{batch}', [QualityController::class, 'show'])->name('quality.show');
    Route::post('/quality/batches/{batch}', [QualityController::class, 'store'])
        ->middleware('role:supplier,admin')
        ->name('quality.store');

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
});
