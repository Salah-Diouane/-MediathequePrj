<?php

namespace App\Enum;

enum ReservationStatus: string
{
    case EN_ATTENTE = 'en_attente'; // dans la file d'attente
    case EN_TRANSIT = 'en_transit'; // un exemplaire lui est attribué et voyage vers le site de retrait
    case PRETE = 'prete';           // exemplaire mis de côté au site de retrait
    case HONOREE = 'honoree';       // transformée en prêt
    case ANNULEE = 'annulee';
    case EXPIREE = 'expiree';       // non retirée dans le délai

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::EN_TRANSIT => 'Exemplaire en route',
            self::PRETE => 'À retirer',
            self::HONOREE => 'Honorée',
            self::ANNULEE => 'Annulée',
            self::EXPIREE => 'Expirée',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::EN_ATTENTE, self::EN_TRANSIT, self::PRETE], true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::EN_ATTENTE, self::EN_TRANSIT, self::PRETE];
    }
}
