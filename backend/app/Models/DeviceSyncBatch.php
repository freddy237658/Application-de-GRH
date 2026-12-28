<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lot de synchronisation d'un kiosque : la file locale envoyée au retour du réseau (cahier §7.3).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $device_id
 * @property string $batch_uuid
 * @property Carbon $received_at
 * @property int $events_count
 * @property int $accepted_count
 * @property int $duplicate_count
 * @property int $conflict_count
 * @property int $rejected_count
 * @property string $status
 * @property array<string, mixed>|null $error_summary
 * @property Carbon $updated_at
 * @property-read Device|null $device
 */
class DeviceSyncBatch extends Model
{
    use BelongsToOrganization;

    public const STATUSES = ['processing' => 'En cours', 'processed' => 'Traité', 'partial' => 'Avec conflits', 'failed' => 'Échec'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'error_summary' => 'array'];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** Lot du kiosque, créé au premier événement reçu (même UUID renvoyé : même lot). */
    public static function open(Device $device, string $uuid): self
    {
        static::withoutGlobalScopes()->insertOrIgnore([
            'organization_id' => $device->organization_id,
            'device_id' => $device->id,
            'batch_uuid' => $uuid,
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var self $batch */
        $batch = static::withoutGlobalScopes()->where('batch_uuid', $uuid)->firstOrFail();

        return $batch;
    }

    /** Compte un résultat ; le lot est « avec conflits » dès qu'un événement n'est pas accepté tel quel. */
    public function count(string $result, ?string $reason = null): void
    {
        $column = match ($result) {
            'accepted' => 'accepted_count',
            'duplicate' => 'duplicate_count',
            'conflict' => 'conflict_count',
            default => 'rejected_count',
        };
        $errors = $this->error_summary ?? [];
        if ($reason !== null && $result !== 'accepted' && $result !== 'duplicate') {
            $errors[$reason] = ($errors[$reason] ?? 0) + 1;
        }
        $this->forceFill([
            'events_count' => $this->events_count + 1,
            $column => $this->{$column} + 1,
            'error_summary' => $errors ?: null,
        ]);
        $this->status = $this->conflict_count + $this->rejected_count > 0 ? 'partial' : 'processed';
        $this->save();
    }
}
