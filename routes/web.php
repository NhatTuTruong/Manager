<?php

use App\Http\Controllers\DisplayCurrencyController;
use App\Http\Controllers\GoogleAdsOAuthController;
use App\Http\Controllers\HeaderNotificationReadController;
use App\Services\CommissionCsvService;
use App\Services\PaymentCsvService;
use App\Services\StoreCsvService;
use App\Services\WorkScheduleCsvService;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::post('/display-currency', DisplayCurrencyController::class)->name('display-currency.update');
    Route::post('/notifications/read', [HeaderNotificationReadController::class, 'store'])->name('notifications.read');
    Route::post('/notifications/read-all', [HeaderNotificationReadController::class, 'storeAll'])->name('notifications.read-all');
    Route::get('/google-ads/oauth/redirect', [GoogleAdsOAuthController::class, 'redirect'])->name('google-ads.oauth.redirect');
    Route::get('/google-ads/oauth/callback', [GoogleAdsOAuthController::class, 'callback'])->name('google-ads.oauth.callback');
    Route::get('/samples/store.csv', fn (StoreCsvService $csv) => $csv->downloadSample())->name('samples.stores');
    Route::get('/samples/hoa-hong.csv', fn (CommissionCsvService $csv) => $csv->downloadSample())->name('samples.commissions');
    Route::get('/samples/thanh-toan.csv', fn (PaymentCsvService $csv) => $csv->downloadSample())->name('samples.payments');
    Route::get('/samples/lich-lam-viec.csv', fn (WorkScheduleCsvService $csv) => $csv->downloadSample())->name('samples.work-schedules');
});
