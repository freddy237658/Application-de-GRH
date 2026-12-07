<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $name
 * @property string $code
 * @property string|null $description
 * @property int|null $responsible_user_id
 * @property RecordStatus $status
 * @property-read User|null $responsible
 */
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use BelongsToOrganization, HasFactory, HasPublicId;

    /** Valeur par défaut connue avant relecture en base. */
    protected $attributes = ['status' => 'active'];

    protected $fillable = ['name', 'code', 'description', 'responsible_user_id', 'status'];

    protected function casts(): array
    {
        return ['status' => RecordStatus::class];
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
