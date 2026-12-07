<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Filtre automatiquement chaque requête sur l'organisation courante
 * et remplit organization_id à la création.
 * Deuxième couche d'isolation, après les clés étrangères composites en base.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $builder) {
            $current = app(CurrentOrganization::class);
            if ($current->isSet()) {
                $builder->where($builder->qualifyColumn('organization_id'), $current->id());
            }
        });

        static::creating(function ($model) {
            $current = app(CurrentOrganization::class);
            if ($model->organization_id === null && $current->isSet()) {
                $model->organization_id = $current->id();
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
