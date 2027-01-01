<?php

use App\Http\Controllers\PhoneSyncController;
use Illuminate\Support\Facades\Route;

// The Android app, over the shop Wi-Fi. No login or cookies: messages are encrypted with the phone's own key
Route::post('/phone/pair', [PhoneSyncController::class, 'pair'])->middleware('throttle:10,1');
Route::post('/phone/sync', [PhoneSyncController::class, 'sync'])->middleware('throttle:600,1');
