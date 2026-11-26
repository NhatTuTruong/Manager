<?php

use App\Http\Controllers\GoogleAdsScriptIngestController;
use Illuminate\Support\Facades\Route;

Route::post('/ads/ingest', GoogleAdsScriptIngestController::class)
    ->middleware('throttle:60,1')
    ->name('api.ads.ingest');
