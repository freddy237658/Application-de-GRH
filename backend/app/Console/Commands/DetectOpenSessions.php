<?php

namespace App\Console\Commands;

use App\Enums\SessionState;
use App\Models\AttendanceAnomaly;
use App\Models\OrganizationSettings;
use App\Models\WorkSession;
use Illuminate\Console\Command;

/**
 * Signale les journées restées ouvertes (arrivée sans départ, pause non clôturée) au-delà du délai
 * fixé par chaque organisation (open_session_alert_hours). Une seule anomalie par session.
 */
class DetectOpenSessions extends Command
{
    protected $signature = 'innov:attendance:detect-open';

    protected $description = 'Crée les anomalies « arrivée sans départ » et « pause non clôturée »';

    public function handle(): int
    {
        $created = 0;
        $settings = OrganizationSettings::withoutGlobalScopes()->get(['organization_id', 'open_session_alert_hours'])->keyBy('organization_id');

        WorkSession::withoutGlobalScopes()
            ->whereIn('state', [SessionState::Working->value, SessionState::OnBreak->value])
            ->whereNotNull('opened_at')
            ->orderBy('id')
            ->chunkById(500, function ($sessions) use ($settings, &$created) {
                foreach ($sessions as $session) {
                    $hours = $settings->get($session->organization_id)->open_session_alert_hours ?? 14;
                    if ($session->opened_at->gt(now()->subHours($hours))) {
                        continue;
                    }
                    $type = $session->state === SessionState::OnBreak ? 'open_break' : 'open_session';
                    $exists = AttendanceAnomaly::withoutGlobalScopes()->where('work_session_id', $session->id)->where('anomaly_type', $type)->exists();
                    if ($exists) {
                        continue;
                    }
                    $anomaly = new AttendanceAnomaly;
                    $anomaly->forceFill([
                        'organization_id' => $session->organization_id,
                        'employee_id' => $session->employee_id,
                        'work_session_id' => $session->id,
                        'anomaly_type' => $type,
                        'severity' => 'medium',
                        'details' => ['opened_at' => $session->opened_at->toIso8601String(), 'threshold_hours' => $hours],
                    ])->save();
                    $created++;
                }
            });

        $this->info("{$created} anomalie(s) créée(s).");

        return self::SUCCESS;
    }
}
