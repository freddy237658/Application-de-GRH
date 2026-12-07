<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicId;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int|null $department_id
 * @property string $employee_number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $job_title
 * @property Carbon|null $hire_date
 * @property RecordStatus $status
 * @property Carbon|null $deactivated_at
 * @property-read Department|null $department
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToOrganization, HasFactory, HasPublicId;

    /** Valeur par défaut connue avant relecture en base. */
    protected $attributes = ['status' => 'active'];

    protected $fillable = [
        'department_id', 'employee_number', 'first_name', 'last_name',
        'photo_path', 'email', 'phone', 'job_title', 'hire_date',
    ];

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            'hire_date' => 'date',
            'deactivated_at' => 'datetime',
        ];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<EmployeeScheduleAssignment, $this> */
    public function scheduleAssignments(): HasMany
    {
        return $this->hasMany(EmployeeScheduleAssignment::class)->orderByDesc('effective_from');
    }
}
