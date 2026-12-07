<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de l'organisation ; les valeurs par défaut sont posées par la base.
 */
class OrganizationSettings extends Model
{
    use BelongsToOrganization;

    protected $table = 'organization_settings';

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'early_leave_enabled' => 'boolean',
            'photo_required' => 'boolean',
            'gps_enabled' => 'boolean',
            'sound_enabled' => 'boolean',
            'extra' => 'array',
        ];
    }
}
