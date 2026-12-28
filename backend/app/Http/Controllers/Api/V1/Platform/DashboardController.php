<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\DeviceStatus;
use App\Enums\OrganizationStatus;
use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Chiffres globaux de la plateforme pour l'équipe INNOVTECH. */
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $byStatus = DB::table('organizations')->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'organizations_active' => (int) ($byStatus[OrganizationStatus::Active->value] ?? 0),
            'organizations_suspended' => (int) ($byStatus[OrganizationStatus::Suspended->value] ?? 0),
            'employees_active' => DB::table('employees')->where('status', RecordStatus::Active->value)->count(),
            'devices_active' => DB::table('devices')->where('status', DeviceStatus::Active->value)->count(),
            'devices_online' => DB::table('devices')->where('status', DeviceStatus::Active->value)
                ->where('last_seen_at', '>', now()->subMinutes(Device::OFFLINE_AFTER_MINUTES))->count(),
            'pending_admin_invitations' => DB::table('users')->where('role', UserRole::OrgAdmin->value)
                ->where('status', UserStatus::Invited->value)->count(),
        ]);
    }
}
