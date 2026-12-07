<?php

namespace App\Support;

use App\Models\Organization;

/**
 * Organisation de la requête en cours.
 * Elle vient toujours du compte connecté ou du jeton d'appareil, jamais d'un paramètre d'URL.
 */
class CurrentOrganization
{
    private ?Organization $organization = null;

    public function set(?Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function get(): ?Organization
    {
        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->organization?->id;
    }

    public function isSet(): bool
    {
        return $this->organization !== null;
    }
}
