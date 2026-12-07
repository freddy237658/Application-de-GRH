<?php

namespace App\Enums;

/** Statut des référentiels désactivables (départements, employés, horaires). */
enum RecordStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
