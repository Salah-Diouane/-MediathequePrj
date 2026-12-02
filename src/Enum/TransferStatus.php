<?php

namespace App\Enum;

enum TransferStatus: string
{
    case EN_COURS = 'en_cours';
    case RECU = 'recu';
    case ANNULE = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::EN_COURS => 'En cours',
            self::RECU => 'Reçu',
            self::ANNULE => 'Annulé',
        };
    }
}
