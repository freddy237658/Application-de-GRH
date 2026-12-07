<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Identifiant public (UUID) exposé par l'API à la place de l'identifiant interne.
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function ($model) {
            $model->public_id ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * Une valeur qui n'est pas un UUID (par exemple un identifiant interne) donne 404, jamais 500.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if (($field === null || $field === 'public_id') && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }
}
