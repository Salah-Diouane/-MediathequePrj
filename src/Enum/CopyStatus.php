<?php

namespace App\Enum;

/**
 * Cycle de vie d'un exemplaire physique.
 */
enum CopyStatus: string
{
    case DISPONIBLE = 'disponible';   // en rayon, empruntable
    case EMPRUNTE = 'emprunte';       // prêt en cours
    case MIS_DE_COTE = 'mis_de_cote'; // réservé et attendu par un adhérent au guichet
    case EN_TRANSIT = 'en_transit';   // en navette entre deux sites
    case EN_REPARATION = 'en_reparation';
    case PERDU = 'perdu';
    case RETIRE = 'retire';           // pilonné / trop abîmé

    public function label(): string
    {
        return match ($this) {
            self::DISPONIBLE => 'Disponible',
            self::EMPRUNTE => 'Emprunté',
            self::MIS_DE_COTE => 'Mis de côté',
            self::EN_TRANSIT => 'En transit',
            self::EN_REPARATION => 'En réparation',
            self::PERDU => 'Perdu',
            self::RETIRE => 'Retiré',
        };
    }

    /** Exemplaire faisant toujours partie du fonds actif (compté dans les statistiques). */
    public function isInCollection(): bool
    {
        return !in_array($this, [self::PERDU, self::RETIRE], true);
    }
}
