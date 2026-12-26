<?php

use HelloSquare\Addons\Phone\Http\CallRecordingController;
use HelloSquare\Addons\Phone\Http\PhoneController;
use HelloSquare\Addons\Phone\Livewire\Calls;
use HelloSquare\Addons\Phone\Livewire\PhoneSettings;
use HelloSquare\Addons\Phone\PhonePermission;
use Illuminate\Support\Facades\Route;

// Admin routes of the office phone (prefix, "admin." names and staff middleware come from the core).
// The browser phone's own endpoints: each also checks the person has a line.
Route::middleware(['can:'.PhonePermission::USE, 'throttle:120,1,phone.admin'])->prefix('/phone')->name('phone.')
    ->controller(PhoneController::class)->group(function () {
        Route::get('/config', 'config')->name('config');
        Route::get('/lookup', 'lookup')->name('lookup');
        Route::post('/calls', 'start')->name('start');
        Route::post('/calls/{call}/answered', 'answered')->name('answered');
        Route::post('/calls/{call}/ended', 'ended')->name('ended');
        Route::post('/calls/{call}/recording', [CallRecordingController::class, 'store'])->name('record');
    });
// Call history: everyone with the phone sees their own calls; "see every staff member's calls" sees all.
Route::livewire('/calls', Calls::class)
    ->middleware('permission:'.PhonePermission::USE.'|'.PhonePermission::VIEW_ALL)
    ->name('calls.index');
Route::get('/calls/{call}/recording', [CallRecordingController::class, 'show'])
    ->middleware('permission:'.PhonePermission::USE.'|'.PhonePermission::VIEW_ALL)
    ->name('calls.recording');
Route::livewire('/settings/phone', PhoneSettings::class)
    ->middleware('can:'.PhonePermission::MANAGE)
    ->name('settings.phone');
