<?php

use App\Http\Controllers\Api\V1\Kiosk\KioskController;
use App\Http\Middleware\AuthenticateDevice;
use Illuminate\Support\Facades\Route;

/*
| API du kiosque : /api/v1/kiosk/*. Hors du groupe « api » : ni session, ni cookie, ni CSRF.
| Seul le jeton d'appareil (Authorization: Device …) est accepté, jamais une session admin.
*/
Route::post('pair', [KioskController::class, 'pair'])->middleware('throttle:kiosk-pair');

Route::middleware([AuthenticateDevice::class, 'throttle:kiosk'])->group(function () {
    Route::get('config', [KioskController::class, 'config']);
    Route::post('heartbeat', [KioskController::class, 'heartbeat']);
    Route::get('registry', [KioskController::class, 'registry']);
    Route::post('badges/resolve', [KioskController::class, 'resolveBadge']);
    Route::post('pin/resolve', [KioskController::class, 'resolvePin']);
    Route::post('attendance', [KioskController::class, 'record']);
    Route::post('attendance/{eventUuid}/dispute', [KioskController::class, 'dispute'])->whereUuid('eventUuid');
});
