<?php

namespace App\Enum;

enum TransferReason: string
{
    case RESERVATION = 'reservation';         // servir une réservation sur l'autre site
    case RETOUR_RATTACHEMENT = 'retour';      // exemplaire rendu sur le site qui n'est pas le sien
    case REEQUILIBRAGE = 'reequilibrage';     // décision du bibliothécaire

    public function label(): string
    {
        return match ($this) {
            self::RESERVATION => 'Réservation',
            self::RETOUR_RATTACHEMENT => 'Retour au site de rattachement',
            self::REEQUILIBRAGE => 'Rééquilibrage des fonds',
        };
    }
}
