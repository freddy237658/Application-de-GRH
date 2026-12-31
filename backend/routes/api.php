<?php

use App\Http\Controllers\Api\V1\Admin\AdjustmentController;
use App\Http\Controllers\Api\V1\Admin\AnomalyController;
use App\Http\Controllers\Api\V1\Admin\AttendanceController;
use App\Http\Controllers\Api\V1\Admin\BadgeController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DepartmentController;
use App\Http\Controllers\Api\V1\Admin\DeviceController;
use App\Http\Controllers\Api\V1\Admin\EmployeeController;
use App\Http\Controllers\Api\V1\Admin\EmployeePinController;
use App\Http\Controllers\Api\V1\Admin\JustificationController;
use App\Http\Controllers\Api\V1\Admin\OrganizationController;
use App\Http\Controllers\Api\V1\Admin\SessionController as WorkSessionController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\SyncBatchController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\WorkScheduleController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Platform\DashboardController as PlatformDashboardController;
use App\Http\Controllers\Api\V1\Platform\OrganizationController as PlatformOrganizationController;
use App\Http\Controllers\Api\V1\Platform\SessionController as PlatformSessionController;
use App\Http\Controllers\Api\V1\Site\DemoRequestController;
use App\Http\Middleware\EnsureOrgAdmin;
use App\Http\Middleware\EnsurePlatformOperator;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

/*
| API INNOVPOINTAGE — toutes les routes sont préfixées par /api/v1.
| Espaces : auth (public), admin (session Sanctum + organisation), platform (équipe INNOVTECH),
| kiosk (jeton d'appareil) dans routes/kiosk.php.
*/
Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class)->name('health');

    // Site vitrine (relais Nginx /api/demande), sans connexion.
    Route::post('site/demo-requests', DemoRequestController::class)->middleware('throttle:demo-request');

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

        Route::get('badges', [BadgeController::class, 'index']);
        Route::post('badges/print', [BadgeController::class, 'print']);
        Route::post('badges/{badge}/revoke', [BadgeController::class, 'revoke']);
        Route::post('badges/{badge}/renew', [BadgeController::class, 'renew']);
        Route::get('employees/{employee}/badges', [BadgeController::class, 'history']);
        Route::post('employees/{employee}/badges', [BadgeController::class, 'store']);
        Route::post('employees/{employee}/pin', [EmployeePinController::class, 'store']);
        Route::delete('employees/{employee}/pin', [EmployeePinController::class, 'destroy']);

        Route::apiResource('devices', DeviceController::class)->except('destroy');
        Route::post('devices/{device}/pairing-code', [DeviceController::class, 'pairingCode']);
        Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke']);
        Route::put('devices/{device}/zone', [DeviceController::class, 'zone']);
        Route::delete('devices/{device}/zone', [DeviceController::class, 'removeZone']);

        Route::get('attendance/presence', [AttendanceController::class, 'presence']);
        Route::get('attendance/logs', [AttendanceController::class, 'logs']);
        Route::get('attendance/logs/{event}/photo', [AttendanceController::class, 'photo']);
        Route::post('attendance/logs/{event}/justifications', [JustificationController::class, 'store']);

        // Suivi RH (L4)
        Route::get('dashboard', DashboardController::class);
        Route::get('attendance/punctuality', [WorkSessionController::class, 'punctuality']);
        Route::get('attendance/sessions/{session}', [WorkSessionController::class, 'show']);
        Route::get('employees/{employee}/attendance', [WorkSessionController::class, 'employeeHistory']);
        Route::get('anomalies', [AnomalyController::class, 'index']);
        Route::patch('anomalies/{anomaly}', [AnomalyController::class, 'update']);
        Route::post('anomalies/{anomaly}/accept-event', [AnomalyController::class, 'acceptEvent']);
        Route::get('sync-batches', [SyncBatchController::class, 'index']);
        Route::get('justifications', [JustificationController::class, 'index']);
        Route::post('justifications/{justification}/review', [JustificationController::class, 'review']);
        Route::get('attendance-adjustments', [AdjustmentController::class, 'index']);
        Route::post('attendance-adjustments', [AdjustmentController::class, 'store']);

        Route::get('schedules/weekly', [WorkScheduleController::class, 'weekly']);
        Route::apiResource('schedules', WorkScheduleController::class)->except('destroy');
        Route::post('schedules/{schedule}/deactivate', [WorkScheduleController::class, 'deactivate']);
        Route::post('schedules/{schedule}/assignments', [WorkScheduleController::class, 'assign']);
    });

    // Espace INNOVTECH (superadministrateur) : connexion distincte, réservée aux opérateurs plateforme.
    Route::prefix('platform')->group(function () {
        Route::post('auth/login', [PlatformSessionController::class, 'store'])->middleware('throttle:platform-login');

        Route::middleware(['auth:sanctum', EnsurePlatformOperator::class])->group(function () {
            Route::get('auth/me', [PlatformSessionController::class, 'show']);
            Route::post('auth/logout', [PlatformSessionController::class, 'destroy']);

            Route::get('dashboard', PlatformDashboardController::class);
            Route::get('organizations', [PlatformOrganizationController::class, 'index']);
            Route::post('organizations', [PlatformOrganizationController::class, 'store']);
            Route::get('organizations/{organization}', [PlatformOrganizationController::class, 'show']);
            Route::put('organizations/{organization}', [PlatformOrganizationController::class, 'update']);
            Route::post('organizations/{organization}/suspend', [PlatformOrganizationController::class, 'suspend']);
            Route::post('organizations/{organization}/activate', [PlatformOrganizationController::class, 'activate']);
            Route::post('organizations/{organization}/admins', [PlatformOrganizationController::class, 'inviteAdmin']);
            Route::post('organizations/{organization}/users/{user}/resend-invitation', [PlatformOrganizationController::class, 'resendInvitation']);
        });
    });
});
