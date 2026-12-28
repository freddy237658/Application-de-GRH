<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DeviceStatus;
use App\Enums\RecordStatus;
use App\Enums\SessionState;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAnomaly;
use App\Models\AttendanceJustification;
use App\Models\AttendanceLog;
use App\Models\Device;
use App\Models\Employee;
use App\Models\WorkSession;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** Tableau de bord RH (cahier module 01) : chiffres du jour, files à traiter, kiosques, derniers pointages. */
class DashboardController extends Controller
{
    public function __invoke(CurrentOrganization $current): JsonResponse
    {
        $organization = $current->get();
        assert($organization !== null);
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($organization->timezone)->toDateString();

        $sessions = WorkSession::query()->whereDate('service_date', $today)->get(['id', 'state', 'late_over_tolerance_minutes', 'early_leave_minutes']);
        $devices = Device::query()->where('status', DeviceStatus::Active)->orderBy('name')->get();

        $recent = AttendanceLog::query()->with('employee:id,organization_id,public_id,first_name,last_name')
            ->where('processing_status', 'accepted')->orderByDesc('occurred_at')->orderByDesc('id')->limit(8)->get();

        return response()->json([
            'date' => $today,
            'generated_at' => $now->toIso8601String(),
            'employees_active' => Employee::query()->where('status', RecordStatus::Active)->count(),
            'present' => $sessions->whereIn('state', [SessionState::Working, SessionState::OnBreak])->count(),
            'on_break' => $sessions->where('state', SessionState::OnBreak)->count(),
            'departed' => $sessions->where('state', SessionState::Closed)->count(),
            'late' => $sessions->where('late_over_tolerance_minutes', '>', 0)->count(),
            'early_leaves' => $sessions->where('early_leave_minutes', '>', 0)->count(),
            'anomalies_open' => AttendanceAnomaly::query()->whereIn('status', ['open', 'in_progress'])->count(),
            'justifications_pending' => AttendanceJustification::query()->where('status', 'pending')->count(),
            'devices' => $devices->map(fn (Device $d) => [
                'id' => $d->public_id,
                'name' => $d->name,
                'online' => $d->isOnline(),
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'queue_size' => $d->last_known_queue_size,
            ]),
            'recent' => $recent->map(fn (AttendanceLog $l) => [
                'id' => $l->event_uuid,
                'type' => $l->event_type->value,
                'type_label' => $l->event_type->label(),
                'occurred_at' => $l->occurred_at->toIso8601String(),
                'employee' => $l->employee->fullName(),
            ]),
        ]);
    }
}
