<?php

namespace App\Service\Circulation;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Décide du sort d'un exemplaire qui redevient libre (retour, fin de mise de côté,
 * réception d'une navette, annulation) :
 *  1. le premier réservant de la file est servi (mise de côté sur place, ou navette vers son site de retrait) ;
 *  2. sinon, s'il n'est pas sur son site de rattachement, il y repart ;
 *  3. sinon il retourne en rayon.
 */
class CopyDispatcher
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationRepository $reservations,
        private readonly LibraryPolicy $policy,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return string description lisible de ce qui a été décidé */
    public function dispatch(Copy $copy, Site $site): string
    {
        $copy->setCurrentSite($site);
        $next = $this->reservations->findNextWaiting($copy->getEdition());

        if ($next) {
            return $this->serve($next, $copy, $site);
        }

        if ($copy->getHomeSite()->getId() !== $site->getId()) {
            $this->sendCopy($copy, $site, $copy->getHomeSite(), TransferReason::RETOUR_RATTACHEMENT);

            return sprintf('À renvoyer vers %s (site de rattachement).', $copy->getHomeSite()->getName());
        }

        $copy->setStatus(CopyStatus::DISPONIBLE);

        return 'Remis en rayon.';
    }

    public function serve(Reservation $reservation, Copy $copy, Site $site): string
    {
        $reservation->setAssignedCopy($copy);
        if ($reservation->getPickupSite()->getId() === $site->getId()) {
            $this->hold($reservation, $copy);

            return sprintf('Mis de côté pour %s jusqu\'au %s.', $reservation->getMember()->getFullName(), $reservation->getHoldUntil()->format('d/m/Y'));
        }

        $reservation->setStatus(ReservationStatus::EN_TRANSIT);
        $this->sendCopy($copy, $site, $reservation->getPickupSite(), TransferReason::RESERVATION, $reservation);

        return sprintf('Réservé par %s : à envoyer vers %s.', $reservation->getMember()->getFullName(), $reservation->getPickupSite()->getName());
    }

    public function hold(Reservation $reservation, Copy $copy): void
    {
        $now = $this->clock->now();
        $copy->setStatus(CopyStatus::MIS_DE_COTE);
        $reservation->setAssignedCopy($copy);
        $reservation->setStatus(ReservationStatus::PRETE);
        $reservation->setReadyAt($now);
        $reservation->setHoldUntil($now->modify(sprintf('+%d days', $this->policy->holdDays))->setTime(23, 59, 59));
    }

    public function sendCopy(Copy $copy, Site $from, Site $to, TransferReason $reason, ?Reservation $reservation = null): Transfer
    {
        $copy->setStatus(CopyStatus::EN_TRANSIT);
        $copy->setCurrentSite($from);
        $transfer = new Transfer($copy, $from, $to, $reason, $this->clock->now(), $reservation);
        $this->em->persist($transfer);

        return $transfer;
    }
}
