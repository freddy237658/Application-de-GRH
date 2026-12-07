<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
| API INNOVPOINTAGE — toutes les routes sont préfixées par /api/v1.
| Espaces prévus : auth, admin (session Sanctum), kiosk (jeton d'appareil).
*/
Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class)->name('health');
});
