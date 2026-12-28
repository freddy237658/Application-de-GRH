<?php

namespace App\Enums;

/** État d'une session de travail (une par employé et par date de service). */
enum SessionState: string
{
    case Working = 'working';
    case OnBreak = 'on_break';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Working => 'Au travail',
            self::OnBreak => 'En pause',
            self::Closed => 'Parti',
        };
    }
}
