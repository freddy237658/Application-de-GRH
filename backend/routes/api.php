<?php

use App\Http\Controllers\Api\V1\Admin\DepartmentController;
use App\Http\Controllers\Api\V1\Admin\EmployeeController;
use App\Http\Controllers\Api\V1\Admin\OrganizationController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\WorkScheduleController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Middleware\EnsureOrgAdmin;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

/*
| API INNOVPOINTAGE — toutes les routes sont préfixées par /api/v1.
| Espaces : auth (public), admin (session Sanctum + organisation), kiosk (jeton d'appareil, lot L2).
*/
Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class)->name('health');

    Route::prefix('auth')->group(function () {
        Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login');
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');

        Route::get('config', [RegistrationController::class, 'config']);
        Route::post('register', [RegistrationController::class, 'store'])->middleware('throttle:register');
        Route::post('verify-email', [EmailVerificationController::class, 'verify'])->middleware('throttle:account-token');
        Route::get('invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:account-token');
        Route::post('invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:account-token');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('me', [SessionController::class, 'show']);
            Route::post('logout', [SessionController::class, 'destroy']);
            Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:verification-email');
            Route::put('profile', [ProfileController::class, 'update']);
            Route::put('password', [ProfileController::class, 'password']);
            Route::post('logout-other-devices', [ProfileController::class, 'logoutOtherDevices']);
        });
    });

    Route::prefix('admin')->middleware(['auth:sanctum', ResolveOrganization::class])->group(function () {
        Route::get('organization', [OrganizationController::class, 'show']);
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/{user}', [UserController::class, 'show']);
        Route::middleware(EnsureOrgAdmin::class)->group(function () {
            Route::post('users', [UserController::class, 'store']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate']);
            Route::post('users/{user}/activate', [UserController::class, 'activate']);
            Route::post('users/{user}/resend-invitation', [UserController::class, 'resendInvitation']);
        });

        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);

        Route::apiResource('departments', DepartmentController::class)->except('destroy');
        Route::post('departments/{department}/deactivate', [DepartmentController::class, 'deactivate']);
        Route::post('departments/{department}/activate', [DepartmentController::class, 'activate']);

        Route::apiResource('employees', EmployeeController::class)->except('destroy');
        Route::post('employees/{employee}/deactivate', [EmployeeController::class, 'deactivate']);
        Route::post('employees/{employee}/activate', [EmployeeController::class, 'activate']);

        Route::get('schedules/weekly', [WorkScheduleController::class, 'weekly']);
        Route::apiResource('schedules', WorkScheduleController::class)->except('destroy');
        Route::post('schedules/{schedule}/deactivate', [WorkScheduleController::class, 'deactivate']);
        Route::post('schedules/{schedule}/assignments', [WorkScheduleController::class, 'assign']);
    });
});
