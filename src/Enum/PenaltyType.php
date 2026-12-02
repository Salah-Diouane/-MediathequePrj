<?php

namespace App\Enum;

enum PenaltyType: string
{
    case RETARD = 'retard';
    case PERTE = 'perte';
    case DEGRADATION = 'degradation';

    public function label(): string
    {
        return match ($this) {
            self::RETARD => 'Retard',
            self::PERTE => 'Perte',
            self::DEGRADATION => 'Dégradation',
        };
    }
}
