<?php

namespace App\Http\Controllers\Api\V1\Kiosk;

use App\Actions\Device\PairDeviceAction;
use App\Enums\AttendanceEventType;
use App\Enums\BadgeStatus;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAnomaly;
use App\Models\AttendanceLog;
use App\Models\Device;
use App\Models\DeviceSyncBatch;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\OrganizationSettings;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\AttendanceRecorder;
use App\Services\Badge\BadgeTokenService;
use App\Services\Pin\PinService;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * API du kiosque (jeton d'appareil). Aucune route d'administration n'est accessible ici.
 */
class KioskController extends Controller
{
    /** Délai pour « Pas moi / annuler » sur la tablette après un pointage. */
    public const DISPUTE_WINDOW_SECONDS = 30;

    /** Badges invalides tolérés par minute et par kiosque, avant une pause de 30 s. */
    private const INVALID_BADGES_PER_MINUTE = 10;

    public function __construct(private readonly CurrentOrganization $current) {}

    public function pair(Request $request, PairDeviceAction $pair): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ]);

        $result = $pair->execute($data['code'], $data['app_version'] ?? null);
        if (! $result) {
            DB::table('failed_attempts')->insert([
                'kind' => 'pairing',
                'fingerprint' => hash('sha256', 'pairing|'.$request->ip()),
                'reason' => 'invalid_credentials',
                'occurred_at' => now(),
            ]);

            return response()->json(['message' => 'Code invalide ou expiré. Demandez un nouveau code à votre administrateur.', 'code' => 'invalid_pairing_code'], 422);
        }

        $device = $result['device'];

        return response()->json([
            'token' => $result['token'],
            'device' => $this->deviceInfo($device),
            'organization' => ['id' => $device->organization->public_id, 'name' => $device->organization->name],
        ]);
    }

    public function config(Request $request): JsonResponse
    {
        $organization = $this->current->get();
        abort_unless($organization !== null, 403);
        $settings = OrganizationSettings::query()->firstOrFail();

        return response()->json([
            'organization' => [
                'id' => $organization->public_id,
                'name' => $organization->name,
                'timezone' => $organization->timezone,
                'locale' => $organization->locale,
            ],
            'device' => $this->deviceInfo($this->device($request)),
            'settings' => [
                'photo_required' => $settings->photo_required,
                'gps_enabled' => $settings->gps_enabled,
                'sound_enabled' => $settings->sound_enabled,
                'offline_queue_limit' => $settings->offline_queue_limit,
                'offline_queue_warning' => $settings->offline_queue_warning,
                'registry_ttl_hours' => $settings->registry_ttl_hours,
                'clock_skew_threshold_seconds' => $settings->clock_skew_threshold_seconds,
                'pin_enabled' => $settings->pin_fallback_enabled,
                'express_mode' => $settings->express_mode,
                'express_windows' => $settings->express_windows,
            ],
            'server_time' => now()->toIso8601String(),
            // Après un réenrôlement, la tablette reprend sa numérotation après le dernier pointage reçu.
            'last_sequence' => (int) AttendanceLog::withoutGlobalScopes()->where('device_id', $this->device($request)->id)->max('device_sequence'),
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'app_version' => ['nullable', 'string', 'max:20'],
            'queue_size' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'device_time' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'gps_accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'gps_captured_at' => ['nullable', 'date'],
        ]);

        $device = $this->device($request);
        $settings = OrganizationSettings::query()->first();
        if (isset($data['latitude'], $data['longitude']) && $settings?->gps_enabled) {
            // Une mesure datée dans le futur (horloge de la tablette) est ramenée à l'heure du serveur.
            $capturedAt = isset($data['gps_captured_at']) ? Carbon::parse($data['gps_captured_at'])->min(now()) : now();
            if ($device->last_gps_at === null || $device->last_gps_at->lt($capturedAt)) {
                $device->forceFill([
                    'last_latitude' => $data['latitude'],
                    'last_longitude' => $data['longitude'],
                    'last_gps_accuracy_m' => $data['gps_accuracy_m'] ?? null,
                    'last_gps_at' => $capturedAt,
                ]);
            }
        }
        $skew = isset($data['device_time']) ? (int) round(Carbon::parse($data['device_time'])->diffInSeconds(now(), false) * -1) : null;
        $threshold = (int) $settings?->clock_skew_threshold_seconds;

        $device->forceFill([
            'last_seen_at' => now(),
            'app_version' => $data['app_version'] ?? $device->app_version,
            'last_known_queue_size' => $data['queue_size'] ?? $device->last_known_queue_size,
            'last_clock_skew_seconds' => $skew ?? $device->last_clock_skew_seconds,
        ])->save();

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'clock_skew_seconds' => $skew,
            'clock_suspect' => $skew !== null && abs($skew) > $threshold,
        ]);
    }

    /**
     * Registre local du kiosque : empreinte de badge → employé, sans photo ni contact.
     * Les empreintes des badges révoqués/remplacés permettent un refus explicite hors ligne.
     */
    public function registry(): JsonResponse
    {
        $organizationId = $this->current->id();
        $ttl = (int) OrganizationSettings::query()->value('registry_ttl_hours');

        // Requêtes explicites (jointures) : l'organisation est filtrée à la main sur chaque table.
        $active = DB::table('employee_badges as b')
            ->join('employees as e', fn ($j) => $j->on('e.id', '=', 'b.employee_id')->on('e.organization_id', '=', 'b.organization_id'))
            ->leftJoin('departments as d', 'd.id', '=', 'e.department_id')
            ->where('b.organization_id', $organizationId)
            ->where('b.status', BadgeStatus::Active->value)
            ->where('e.status', RecordStatus::Active->value)
            ->where(fn ($q) => $q->whereNull('b.expires_at')->orWhere('b.expires_at', '>', now()))
            ->orderBy('e.last_name')
            ->get(['b.token_hash', 'b.badge_number', 'b.expires_at', 'e.public_id as employee_id', 'e.first_name', 'e.last_name', 'e.employee_number', 'e.job_title', 'd.name as department']);

        $refused = DB::table('employee_badges as b')
            ->join('employees as e', fn ($j) => $j->on('e.id', '=', 'b.employee_id')->on('e.organization_id', '=', 'b.organization_id'))
            ->where('b.organization_id', $organizationId)
            ->where(fn ($q) => $q->where('b.status', '<>', BadgeStatus::Active->value)
                ->orWhere('e.status', '<>', RecordStatus::Active->value)
                ->orWhere('b.expires_at', '<=', now()))
            ->where('b.updated_at', '>', now()->subDays(180))
            ->get(['b.token_hash', 'b.status', 'b.expires_at', 'e.status as employee_status']);

        // État de présence connu au moment de la synchronisation, pour proposer la bonne action hors ligne.
        $presence = DB::table('work_sessions as s')
            ->join('employees as e', fn ($j) => $j->on('e.id', '=', 's.employee_id')->on('e.organization_id', '=', 's.organization_id'))
            ->where('s.organization_id', $organizationId)
            ->where(fn ($q) => $q->where('s.state', '<>', 'closed')->orWhere('s.service_date', '>=', now()->subDay()->toDateString()))
            ->where('s.service_date', '>=', now()->subDays(2)->toDateString())
            ->orderBy('s.service_date')
            ->get(['e.public_id as employee_id', 's.state', 's.service_date', 's.opened_at', 's.closed_at'])
            ->keyBy('employee_id');

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'valid_until' => now()->addHours($ttl)->toIso8601String(),
            'badges' => $active->map(fn (object $b): array => [
                'hash' => $b->token_hash,
                'badge_number' => $b->badge_number,
                'expires_at' => $b->expires_at ? Carbon::parse($b->expires_at)->toIso8601String() : null,
                'employee' => [
                    'id' => $b->employee_id,
                    'name' => trim($b->first_name.' '.$b->last_name),
                    'employee_number' => $b->employee_number,
                    'job_title' => $b->job_title,
                    'department' => $b->department,
                ],
            ])->values(),
            'refused' => $refused->map(fn (object $b): array => [
                'hash' => $b->token_hash,
                'reason' => $this->refusalCode($b->status, $b->expires_at, $b->employee_status),
            ])->values(),
            'presence' => $presence->map(fn (object $p): array => [
                'employee_id' => $p->employee_id,
                'state' => $p->state,
                'service_date' => $p->service_date,
                'opened_at' => $p->opened_at ? Carbon::parse($p->opened_at)->toIso8601String() : null,
                'closed_at' => $p->closed_at ? Carbon::parse($p->closed_at)->toIso8601String() : null,
            ])->values(),
        ]);
    }

    /**
     * Pointage sans badge : matricule + code PIN (en ligne seulement, les codes ne quittent jamais le serveur).
     * Réponse identique à resolveBadge, avec un ticket signé à joindre au pointage.
     */
    public function resolvePin(Request $request, PinService $pins, AttendanceRecorder $recorder): JsonResponse
    {
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:30'],
            'pin' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
        ], ['pin.regex' => 'Le code se compose de chiffres uniquement.']);

        $device = $this->device($request);
        $settings = OrganizationSettings::query()->firstOrFail();
        if (! $settings->pin_fallback_enabled) {
            return response()->json(['message' => 'Le pointage par code n’est pas activé. Adressez-vous aux RH.', 'code' => 'pin_disabled'], 403);
        }
        // Même plafond que les badges invalides : un kiosque ne sert pas à deviner des codes.
        $limiterKey = 'kiosk-invalid-badge:'.$device->id;
        if (RateLimiter::tooManyAttempts($limiterKey, self::INVALID_BADGES_PER_MINUTE)) {
            return response()->json(['message' => 'Trop d’essais. Patientez quelques secondes.', 'code' => 'too_many_invalid_badges', 'retry_after' => RateLimiter::availableIn($limiterKey)], 429);
        }

        $number = trim($data['employee_number']);
        $employee = Employee::query()->whereRaw('lower(employee_number) = ?', [mb_strtolower($number)])->first();
        $result = match (true) {
            $employee === null => 'unknown',
            $employee->status !== RecordStatus::Active => 'inactive_employee',
            default => $pins->check($employee, $data['pin']),
        };

        if ($result !== 'ok') {
            RateLimiter::hit($limiterKey, 30);
            DB::table('failed_attempts')->insert([
                'organization_id' => $device->organization_id,
                'device_id' => $device->id,
                'kind' => 'pin',
                'fingerprint' => hash('sha256', 'pin|'.mb_strtolower($number)),
                'reason' => $result === 'locked' ? 'pin_locked' : $result,
                'occurred_at' => now(),
            ]);

            return match ($result) {
                'locked' => response()->json(['message' => 'Trop d’erreurs : ce code est bloqué '.PinService::LOCK_MINUTES.' minutes. Adressez-vous aux RH.', 'code' => 'pin_locked'], 423),
                'inactive_employee' => response()->json(['message' => $this->refusalMessage('employee_inactive'), 'code' => 'employee_inactive'], 422),
                // Matricule inconnu, sans code ou code faux : même réponse, pour ne rien révéler.
                default => response()->json(['message' => 'Matricule ou code incorrect.', 'code' => 'pin_invalid'], 422),
            };
        }

        /** @var Employee $employee */
        $organization = $this->current->get();
        assert($organization !== null);

        return response()->json([
            'badge' => null,
            'employee' => $this->employeeInfo($employee),
            'presence' => $recorder->presence($employee, $organization, $settings)->toArray(),
            'pin_ticket' => $pins->ticket($employee, $device),
        ]);
    }

    /** Vérification en ligne d'un QR lu par le kiosque. */
    public function resolveBadge(Request $request, BadgeTokenService $tokens, AttendanceRecorder $recorder): JsonResponse
    {
        $data = $request->validate(['qr' => ['required', 'string', 'max:200']]);
        $badge = $this->usableBadge($request, $tokens, $data['qr']);
        if ($badge instanceof JsonResponse) {
            return $badge;
        }

        $employee = $badge->employee;
        $organization = $this->current->get();
        assert($organization !== null);
        $settings = OrganizationSettings::query()->firstOrFail();

        return response()->json([
            'badge' => ['number' => $badge->badge_number, 'expires_at' => $badge->expires_at?->toIso8601String()],
            'employee' => $this->employeeInfo($badge),
            // État de présence et action proposée (mode hybride, §4.2).
            'presence' => $recorder->presence($employee, $organization, $settings)->toArray(),
        ]);
    }

    /** Pointage en ligne : arrivée, début ou fin de pause, départ, avec photo pour l'arrivée et le départ. */
    public function record(Request $request, BadgeTokenService $tokens, AttendanceRecorder $recorder): JsonResponse
    {
        $data = $request->validate([
            'qr' => ['required_without:pin_ticket', 'nullable', 'string', 'max:200'],
            // Sans badge : ticket signé obtenu par /pin/resolve (matricule + code PIN), jamais le code lui-même.
            'pin_ticket' => ['required_without:qr', 'nullable', 'string', 'max:300'],
            'event_uuid' => ['required', 'uuid'],
            'event_type' => ['required', Rule::enum(AttendanceEventType::class)],
            'selection_mode' => ['required', Rule::in(['auto', 'manual'])],
            'occurred_at' => ['required', 'date', 'after:-7 days', 'before:+5 minutes'],
            'device_sequence' => ['required', 'integer', 'min:1'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'gps_accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'gps_captured_at' => ['nullable', 'date'],
            // JPEG compressé par la tablette (cible 640×480, 30 à 50 Ko).
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg', 'max:400', 'dimensions:max_width=1920,max_height=1920'],
            // Mode hors ligne (§7) : événement mis en file sur la tablette, envoyé plus tard dans un lot.
            'was_offline' => ['sometimes', 'boolean'],
            'registry_stale' => ['sometimes', 'boolean'],
            'clock_offset_seconds' => ['nullable', 'integer', 'between:-604800,604800'],
            'batch_uuid' => ['nullable', 'uuid'],
        ], [
            'occurred_at.before' => 'L\'heure de la tablette est en avance. Vérifiez sa date et son heure.',
            'photo.max' => 'Photo trop lourde (400 Ko au maximum).',
        ]);

        $device = $this->device($request);
        $offline = (bool) ($data['was_offline'] ?? false);
        $batch = null;
        if (isset($data['batch_uuid'])) {
            $batch = DeviceSyncBatch::open($device, strtolower($data['batch_uuid']));
            if ($batch->device_id !== $device->id) {
                return response()->json(['message' => 'Lot de synchronisation inconnu.', 'code' => 'batch_conflict'], 409);
            }
        }

        $input = new AttendanceInput(
            eventUuid: strtolower($data['event_uuid']),
            type: AttendanceEventType::from($data['event_type']),
            selectionMode: $data['selection_mode'],
            occurredAt: CarbonImmutable::parse($data['occurred_at'])->utc(),
            deviceSequence: (int) $data['device_sequence'],
            latitude: isset($data['latitude']) ? (float) $data['latitude'] : null,
            longitude: isset($data['longitude']) ? (float) $data['longitude'] : null,
            gpsAccuracy: isset($data['gps_accuracy_m']) ? (float) $data['gps_accuracy_m'] : null,
            gpsCapturedAt: isset($data['gps_captured_at']) ? CarbonImmutable::parse($data['gps_captured_at']) : null,
            photo: $request->file('photo'),
            wasOffline: $offline,
            registryStale: (bool) ($data['registry_stale'] ?? false),
            clockOffsetSeconds: isset($data['clock_offset_seconds']) ? (int) $data['clock_offset_seconds'] : null,
            syncBatchId: $batch?->id,
            identificationMethod: isset($data['pin_ticket']) ? 'pin' : 'qr',
        );

        if (isset($data['pin_ticket'])) {
            $employee = app(PinService::class)->employeeFromTicket($data['pin_ticket'], $device, $input->occurredAt);
            if ($employee === null) {
                $batch?->count('rejected', 'pin_ticket_invalid');

                return response()->json(['message' => 'Code expiré : saisissez de nouveau votre matricule et votre code.', 'code' => 'pin_ticket_invalid', 'status' => 'rejected'], 422);
            }
            $active = $employee->status === RecordStatus::Active || ($offline && $employee->deactivated_at?->gt($input->occurredAt));
            if (! $active) {
                if (! $offline) {
                    return response()->json(['message' => $this->refusalMessage('employee_inactive'), 'code' => 'employee_inactive'], 422);
                }
                $result = $recorder->recordConflict($device, $employee, $input, 'employee_inactive', $this->refusalMessage('employee_inactive'));
            } else {
                $result = $recorder->record($device, $employee, $input);
            }
            $batch?->count($result['status'], $result['status'] === 'conflict' ? $result['log']->rejection_reason : null);

            return $this->recordResponse($result, $employee);
        }

        if ($offline) {
            // Hors ligne, le badge était accepté par le registre local : un refus serveur devient un conflit conservé.
            [$badge, $reason] = $this->findBadge($device, $tokens, $data['qr'], $input->occurredAt);
            if ($badge === null || $reason === 'other_org') {
                $batch?->count('rejected', 'badge_unknown');

                return response()->json(['message' => $this->refusalMessage('badge_unknown'), 'code' => 'badge_unknown', 'status' => 'rejected'], 422);
            }
            $result = $reason === null
                ? $recorder->record($device, $badge, $input)
                : $recorder->recordConflict($device, $badge, $input, $this->refusalCodeFor($reason), $this->refusalMessage($this->refusalCodeFor($reason)));
        } else {
            $badge = $this->usableBadge($request, $tokens, $data['qr']);
            if ($badge instanceof JsonResponse) {
                return $badge;
            }
            $result = $recorder->record($device, $badge, $input);
        }
        $batch?->count($result['status'], $result['status'] === 'conflict' ? $result['log']->rejection_reason : null);

        return $this->recordResponse($result, $badge->employee);
    }

    /**
     * @param  array{status: string, log: AttendanceLog}  $result
     */
    private function recordResponse(array $result, Employee $employee): JsonResponse
    {
        $log = $result['log'];
        if ($result['status'] === 'conflict' || $log->processing_status === 'conflict') {
            return response()->json([
                'status' => 'conflict',
                'message' => 'Pointage conservé : les RH vont le vérifier.',
                'code' => $log->rejection_reason,
                'event' => ['id' => $log->event_uuid, 'type' => $log->event_type->value, 'label' => $log->event_type->label(), 'occurred_at' => $log->occurred_at->toIso8601String(), 'capture_status' => $log->capture_status],
                'employee' => $this->employeeInfo($employee),
            ], 200);
        }
        $session = $log->workSession;
        $organization = $this->current->get();
        assert($organization !== null && $session !== null);
        $time = $log->occurred_at->setTimezone($organization->timezone)->format('H:i');
        $first = $employee->first_name;

        return response()->json([
            'status' => $result['status'],
            'message' => match ($log->event_type) {
                AttendanceEventType::Arrival => "Bonjour {$first}, arrivée enregistrée à {$time}.",
                AttendanceEventType::BreakStart => "Bonne pause {$first}. Début de pause à {$time}.",
                AttendanceEventType::BreakEnd => "Bon retour {$first}. Fin de pause à {$time}.",
                AttendanceEventType::Departure => "Au revoir {$first}, départ enregistré à {$time}.",
            },
            'event' => [
                'id' => $log->event_uuid,
                'type' => $log->event_type->value,
                'label' => $log->event_type->label(),
                'occurred_at' => $log->occurred_at->toIso8601String(),
                'capture_status' => $log->capture_status,
            ],
            'employee' => $this->employeeInfo($employee),
            'session' => [
                'state' => $session->state->value,
                'late_minutes' => $session->late_over_tolerance_minutes > 0 ? $session->late_minutes : 0,
                'early_leave_minutes' => $session->early_leave_minutes,
                'net_minutes' => $session->net_minutes,
                'is_off_schedule' => $session->is_off_schedule,
            ],
        ], $result['status'] === 'accepted' ? 201 : 200);
    }

    /** Badge valide de l'organisation du kiosque, sinon la réponse de refus (et la tentative est journalisée). */
    private function usableBadge(Request $request, BadgeTokenService $tokens, string $qr): EmployeeBadge|JsonResponse
    {
        $device = $this->device($request);
        $limiterKey = 'kiosk-invalid-badge:'.$device->id;

        if (RateLimiter::tooManyAttempts($limiterKey, self::INVALID_BADGES_PER_MINUTE)) {
            return response()->json([
                'message' => 'Trop de badges invalides. Patientez quelques secondes.',
                'code' => 'too_many_invalid_badges',
                'retry_after' => RateLimiter::availableIn($limiterKey),
            ], 429);
        }

        $hash = $tokens->hash($qr);
        [$badge, $reason] = $this->findBadge($device, $tokens, $qr);

        if ($reason === null) {
            /** @var EmployeeBadge $badge */
            return $badge;
        }

        RateLimiter::hit($limiterKey, 30);
        DB::table('failed_attempts')->insert([
            'organization_id' => $device->organization_id,
            'device_id' => $device->id,
            'kind' => 'badge',
            'fingerprint' => $hash,
            'reason' => $reason,
            'occurred_at' => now(),
        ]);

        $code = $this->refusalCodeFor($reason);

        return response()->json(['message' => $this->refusalMessage($code), 'code' => $code], 422);
    }

    /** @return array{0: EmployeeBadge|null, 1: string|null} badge trouvé et raison de refus (null : utilisable) */
    private function findBadge(Device $device, BadgeTokenService $tokens, string $qr, ?CarbonImmutable $at = null): array
    {
        $badge = $tokens->looksLikeBadge($qr)
            ? EmployeeBadge::withoutGlobalScopes()->with('employee')->where('token_hash', $tokens->hash($qr))->first()
            : null;

        // Hors ligne ($at = heure du pointage) : une révocation, une expiration ou une désactivation
        // survenue après le pointage ne le remet pas en cause (le badge était valable à ce moment-là).
        $after = fn (?CarbonInterface $change): bool => $at !== null && $change !== null && $change->gt($at);
        $reason = match (true) {
            $badge === null => 'unknown',
            $badge->organization_id !== $device->organization_id => 'other_org',
            ($badge->status === BadgeStatus::Revoked || $badge->status === BadgeStatus::Replaced) && ! $after($badge->revoked_at ?? $badge->updated_at) => 'revoked',
            $badge->effectiveStatus() === BadgeStatus::Expired && ! $after($badge->expires_at) => 'expired',
            $badge->employee->status !== RecordStatus::Active && ! $after($badge->employee->deactivated_at) => 'inactive_employee',
            default => null,
        };

        return [$reason === 'other_org' ? null : $badge, $reason];
    }

    /** Un badge d'une autre organisation est présenté comme inconnu. */
    private function refusalCodeFor(string $reason): string
    {
        return match ($reason) {
            'revoked' => 'badge_revoked',
            'expired' => 'badge_expired',
            'inactive_employee' => 'employee_inactive',
            default => 'badge_unknown',
        };
    }

    /** @return array<string, mixed> */
    private function employeeInfo(EmployeeBadge|Employee $who): array
    {
        $employee = $who instanceof EmployeeBadge ? $who->employee : $who;

        return [
            'id' => $employee->public_id,
            'name' => $employee->fullName(),
            'first_name' => $employee->first_name,
            'employee_number' => $employee->employee_number,
            'job_title' => $employee->job_title,
        ];
    }

    private function refusalCode(string $status, ?string $expiresAt, ?string $employeeStatus): string
    {
        return match (true) {
            in_array($status, ['revoked', 'replaced'], true) => 'badge_revoked',
            $status === 'expired' || ($expiresAt !== null && Carbon::parse($expiresAt)->isPast()) => 'badge_expired',
            $employeeStatus !== 'active' => 'employee_inactive',
            default => 'badge_unknown',
        };
    }

    private function refusalMessage(string $code): string
    {
        return match ($code) {
            'badge_revoked' => 'Badge révoqué. Adressez-vous aux RH.',
            'badge_expired' => 'Badge expiré. Adressez-vous aux RH.',
            'employee_inactive' => 'Employé inactif. Adressez-vous aux RH.',
            default => 'Badge non reconnu.',
        };
    }

    /**
     * « Pas moi / annuler » juste après un pointage rapide. Le journal brut ne change jamais :
     * le pointage est signalé aux RH (anomalie haute), qui le corrigent par une régularisation.
     */
    public function dispute(Request $request, string $eventUuid): JsonResponse
    {
        $device = $this->device($request);
        $log = AttendanceLog::withoutGlobalScopes()->where('device_id', $device->id)->where('event_uuid', $eventUuid)->first();
        if (! $log) {
            return response()->json(['message' => 'Pointage introuvable.', 'code' => 'not_found'], 404);
        }
        $seconds = (int) $log->received_at->diffInSeconds(now());
        if ($seconds > self::DISPUTE_WINDOW_SECONDS) {
            return response()->json(['message' => 'Trop tard pour annuler ici : adressez-vous aux RH.', 'code' => 'dispute_expired'], 422);
        }
        $anomaly = AttendanceAnomaly::withoutGlobalScopes()->firstOrNew(['attendance_log_id' => $log->id, 'anomaly_type' => 'disputed_on_kiosk']);
        if (! $anomaly->exists) {
            $anomaly->forceFill([
                'organization_id' => $log->organization_id,
                'employee_id' => $log->employee_id,
                'work_session_id' => $log->work_session_id,
                'device_id' => $device->id,
                'severity' => 'high',
                'details' => ['seconds_after' => $seconds, 'event_type' => $log->event_type->value],
            ])->save();
        }

        return response()->json(['message' => 'C’est noté : ce pointage est signalé aux RH, qui le corrigeront.', 'code' => 'disputed']);
    }

    /** @return array<string, mixed> */
    private function deviceInfo(Device $device): array
    {
        return ['id' => $device->public_id, 'name' => $device->name, 'location_label' => $device->location_label];
    }

    private function device(Request $request): Device
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        return $device;
    }
}
