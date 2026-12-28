<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string $locale
 * @property string|null $logo_path
 * @property OrganizationStatus $status
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasPublicId;

    protected $attributes = ['status' => 'active', 'timezone' => 'Africa/Douala', 'locale' => 'fr'];

    protected $fillable = ['name', 'slug', 'logo_path', 'timezone', 'locale', 'status'];

    protected function casts(): array
    {
        return ['status' => OrganizationStatus::class];
    }

    /** @return HasOne<OrganizationSettings, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(OrganizationSettings::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }
}
