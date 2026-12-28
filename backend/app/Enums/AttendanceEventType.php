<?php

namespace App\Enums;

enum AttendanceEventType: string
{
    case Arrival = 'arrival';
    case BreakStart = 'break_start';
    case BreakEnd = 'break_end';
    case Departure = 'departure';

    public function label(): string
    {
        return match ($this) {
            self::Arrival => 'Arrivée',
            self::BreakStart => 'Début de pause',
            self::BreakEnd => 'Retour de pause',
            self::Departure => 'Départ',
        };
    }

    /** Photo prévue par le cahier des charges : arrivée et départ seulement (§4.5). */
    public function needsPhoto(): bool
    {
        return $this === self::Arrival || $this === self::Departure;
    }
}
