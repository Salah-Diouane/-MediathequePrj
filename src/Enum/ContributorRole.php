<?php

namespace App\Enum;

enum ContributorRole: string
{
    // Rôles portés par l'œuvre (création intellectuelle)
    case AUTEUR = 'auteur';
    case SCENARISTE = 'scenariste';
    case DESSINATEUR = 'dessinateur';
    case REALISATEUR = 'realisateur';
    // Rôles portés par l'édition (manifestation particulière)
    case TRADUCTEUR = 'traducteur';
    case ILLUSTRATEUR = 'illustrateur';
    case PREFACIER = 'prefacier';
    case COLORISTE = 'coloriste';

    public function label(): string
    {
        return match ($this) {
            self::AUTEUR => 'Auteur',
            self::SCENARISTE => 'Scénariste',
            self::DESSINATEUR => 'Dessinateur',
            self::REALISATEUR => 'Réalisateur',
            self::TRADUCTEUR => 'Traducteur',
            self::ILLUSTRATEUR => 'Illustrateur',
            self::PREFACIER => 'Préfacier',
            self::COLORISTE => 'Coloriste',
        };
    }

    public function isWorkLevel(): bool
    {
        return in_array($this, [self::AUTEUR, self::SCENARISTE, self::DESSINATEUR, self::REALISATEUR], true);
    }
}
