<?php

use HelloSquare\Addons\Phone\Http\PhoneWebhookController;
use Illuminate\Support\Facades\Route;

// Office phone (PBX) call records. The random token in the address authenticates the PBX.
Route::post('/phone/{token}', PhoneWebhookController::class)
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->middleware('throttle:600,1,phone.webhook')
    ->name('webhooks.phone');
