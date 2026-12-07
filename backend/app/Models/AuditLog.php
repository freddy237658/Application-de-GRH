<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Entrée du journal d'audit (ajout seulement, jamais modifiée).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'context' => 'array'];
    }
}
