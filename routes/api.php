<?php

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

// API tanpa sesi/CSRF: webhook gateway & integrasi Pluto Studio (token).
Route::post('payment/webhook', [Api\PublicController::class, 'webhook'])->middleware('throttle:120,1,webhook');
Route::get('lisensi/kunci-publik', [Api\PublicController::class, 'publicKey']);
Route::get('studio/ping', [Api\StudioApiController::class, 'ping'])->middleware('throttle:30,1,studio-ping');
Route::post('studio/status', [Api\StudioApiController::class, 'status'])->middleware('throttle:30,1,studio-status');
Route::post('submissions/from-studio', [Api\StudioApiController::class, 'submit'])->middleware('throttle:20,1,studio-kirim');
