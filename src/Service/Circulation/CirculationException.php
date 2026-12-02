<?php

namespace App\Service\Circulation;

/**
 * Violation d'une règle métier : le message est destiné à l'utilisateur final.
 */
class CirculationException extends \DomainException
{
}
