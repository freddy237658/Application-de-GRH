<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code de jumelage à usage unique (empreinte seulement), valable quelques minutes.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $device_id
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property int $created_by
 * @property-read Device $device
 */
class DevicePairingCode extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['device_id', 'code_hash', 'expires_at', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withoutGlobalScopes();
    }
}
