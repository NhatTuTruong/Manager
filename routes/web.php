<?php

use App\Http\Controllers\DisplayCurrencyController;
use App\Http\Controllers\GoogleAdsOAuthController;
use App\Services\CommissionCsvService;
use App\Services\PaymentCsvService;
use App\Services\StoreCsvService;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::post('/display-currency', DisplayCurrencyController::class)->name('display-currency.update');
    Route::get('/google-ads/oauth/redirect', [GoogleAdsOAuthController::class, 'redirect'])->name('google-ads.oauth.redirect');
    Route::get('/google-ads/oauth/callback', [GoogleAdsOAuthController::class, 'callback'])->name('google-ads.oauth.callback');
    Route::get('/samples/store.csv', fn (StoreCsvService $csv) => $csv->downloadSample())->name('samples.stores');
    Route::get('/samples/hoa-hong.csv', fn (CommissionCsvService $csv) => $csv->downloadSample())->name('samples.commissions');
    Route::get('/samples/thanh-toan.csv', fn (PaymentCsvService $csv) => $csv->downloadSample())->name('samples.payments');
});
