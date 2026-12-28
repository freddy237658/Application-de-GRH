<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Anomalie à revoir par les RH (photo manquante, départ sans arrivée, hors horaire…).
 *
 * @property int $id
 * @property int $organization_id
 * @property string $anomaly_type
 * @property string $severity
 * @property string $status
 * @property array<string, mixed>|null $details
 */
class AttendanceAnomaly extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime'];
    }
}
