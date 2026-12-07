<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'horaire. Les sessions de travail copient l'horaire attendu au moment du pointage :
 * modifier un modèle ne change donc pas les calculs passés.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string|null $description
 * @property bool $crosses_midnight
 * @property RecordStatus $status
 * @property-read Collection<int, WorkScheduleDay> $days
 */
class WorkSchedule extends Model
{
    use BelongsToOrganization, HasPublicId;

    /** Valeur par défaut connue avant relecture en base. */
    protected $attributes = ['status' => 'active'];

    protected $fillable = ['name', 'description', 'crosses_midnight', 'status'];

    protected function casts(): array
    {
        return ['status' => RecordStatus::class, 'crosses_midnight' => 'boolean'];
    }

    /** @return HasMany<WorkScheduleDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(WorkScheduleDay::class)->orderBy('weekday');
    }
}
