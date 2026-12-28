<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string $locale
 * @property string|null $logo_path
 * @property string|null $city
 * @property string|null $contact_phone
 * @property Carbon|null $suspended_at
 * @property string|null $suspension_reason
 * @property OrganizationStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasPublicId;

    protected $attributes = ['status' => 'active', 'timezone' => 'Africa/Douala', 'locale' => 'fr'];

    protected $fillable = ['name', 'slug', 'logo_path', 'timezone', 'locale', 'status', 'city', 'contact_phone'];

    protected function casts(): array
    {
        return ['status' => OrganizationStatus::class, 'suspended_at' => 'datetime'];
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

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }
}
