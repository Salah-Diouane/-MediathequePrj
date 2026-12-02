<?php

namespace App\Service\Circulation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paramètres réseau communs à toutes les formules (cf. docs/DECISIONS.md).
 */
final class LibraryPolicy
{
    public function __construct(
        /** Jours pendant lesquels un document réservé reste mis de côté. */
        #[Autowire('%app.hold_days%')] public readonly int $holdDays = 7,
        /** Au-delà de ce montant impayé (centimes), l'adhérent ne peut plus emprunter ni réserver. */
        #[Autowire('%app.blocking_debt%')] public readonly int $blockingDebt = 500,
    ) {
    }
}
