<?php

namespace App\Service\Circulation;

use App\Entity\Copy;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Circulation des exemplaires entre les deux sites.
 */
class TransferService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CopyDispatcher $dispatcher,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Rééquilibrage manuel : l'exemplaire change de site de rattachement. */
    public function rebalance(Copy $copy, Site $to): Transfer
    {
        return $this->transactional(function () use ($copy, $to): Transfer {
            if ($copy->getStatus() !== CopyStatus::DISPONIBLE) {
                throw new CirculationException('Seul un exemplaire disponible en rayon peut être transféré.');
            }
            if ($copy->getCurrentSite()->getId() === $to->getId()) {
                throw new CirculationException('L\'exemplaire est déjà sur ce site.');
            }
            $copy->setHomeSite($to);
            $transfer = $this->dispatcher->sendCopy($copy, $copy->getCurrentSite(), $to, TransferReason::REEQUILIBRAGE);
            $this->em->flush();

            return $transfer;
        });
    }

    public function receive(Transfer $transfer): string
    {
        return $this->transactional(function () use ($transfer): string {
            if ($transfer->getStatus() !== TransferStatus::EN_COURS) {
                throw new CirculationException('Cette navette est déjà réceptionnée.');
            }
            $transfer->setStatus(TransferStatus::RECU)->setReceivedAt($this->clock->now());
            $copy = $transfer->getCopy();
            $copy->setCurrentSite($transfer->getToSite());

            $reservation = $transfer->getReservation();
            if ($reservation && $reservation->getStatus() === ReservationStatus::EN_TRANSIT) {
                $this->dispatcher->hold($reservation, $copy);
                $outcome = sprintf('Mis de côté pour %s.', $reservation->getMember()->getFullName());
            } else {
                // Réservation annulée entre-temps, ou retour au site de rattachement.
                $outcome = $this->dispatcher->dispatch($copy, $transfer->getToSite());
            }
            $this->em->flush();

            return $outcome;
        });
    }
}
