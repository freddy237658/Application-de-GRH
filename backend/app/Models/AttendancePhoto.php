<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Photo d'arrivée ou de départ, en stockage privé (jamais d'URL publique).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $attendance_log_id
 * @property string $storage_disk
 * @property string|null $private_path
 * @property string $mime_type
 * @property int|null $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property string|null $sha256
 * @property Carbon $captured_at
 * @property Carbon|null $uploaded_at
 * @property string $status
 * @property Carbon $purge_due_at
 */
class AttendancePhoto extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'purge_due_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    /** Disque Laravel correspondant à la valeur stockée en base. */
    public function disk(): string
    {
        return $this->storage_disk === 's3' ? 's3' : 'local';
    }
}
