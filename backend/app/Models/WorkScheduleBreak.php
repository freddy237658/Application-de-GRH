<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $start_time
 * @property string $end_time
 * @property bool $is_paid
 */
class WorkScheduleBreak extends Model
{
    protected $fillable = ['start_time', 'end_time', 'is_paid'];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean'];
    }
}
