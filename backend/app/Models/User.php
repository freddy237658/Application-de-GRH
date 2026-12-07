<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Compte administrateur/RH (ou opérateur INNOVTECH, sans organisation).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property UserStatus $status
 * @property Carbon|null $last_login_at
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $invited_at
 * @property int|null $invited_by_id
 * @property Carbon|null $password_changed_at
 * @property-read Organization|null $organization
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToOrganization, HasFactory, HasPublicId, Notifiable;

    protected $attributes = ['status' => 'active'];

    protected $fillable = ['name', 'email', 'password', 'role', 'status', 'organization_id'];

    protected $hidden = ['id', 'password', 'remember_token', 'organization_id', 'employee_id', 'invited_by_id'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isOrgAdmin(): bool
    {
        return $this->role === UserRole::OrgAdmin;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function isPlatformOperator(): bool
    {
        return $this->role === UserRole::PlatformOperator;
    }
}
