<?php

namespace App\Service\Circulation;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\ReservationStatus;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Réservations avec file d'attente FIFO, valables sur tout le réseau.
 */
class ReservationService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationRepository $reservations,
        private readonly CopyRepository $copies,
        private readonly LoanRepository $loans,
        private readonly MemberEligibility $eligibility,
        private readonly CopyDispatcher $dispatcher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function reserve(Member $member, Edition $edition, ?Site $pickupSite = null): Reservation
    {
        return $this->transactional(function () use ($member, $edition, $pickupSite): Reservation {
            $now = $this->clock->now();
            $pickupSite ??= $member->getHomeSite();

            $reasons = $this->eligibility->blockingReasons($member, $now, checkOverdue: false);
            if ($reasons) {
                throw new CirculationException(implode(' ', $reasons));
            }
            if ($this->reservations->findActiveForMemberAndEdition($member, $edition)) {
                throw new CirculationException('Vous avez déjà une réservation en cours pour ce document.');
            }
            if ($this->loans->memberHasActiveLoanOfEdition($member, $edition->getId())) {
                throw new CirculationException('Vous avez déjà ce document en prêt.');
            }
            $plan = $member->getPlan();
            if ($this->reservations->countActiveForMember($member) >= $plan->getMaxReservations()) {
                throw new CirculationException(sprintf('Limite de %d réservations atteinte (formule « %s »).', $plan->getMaxReservations(), $plan->getName()));
            }
            if ($this->copies->countInCollection($edition) === 0) {
                throw new CirculationException('Aucun exemplaire de ce document n\'est au catalogue.');
            }

            $reservation = new Reservation($member, $edition, $pickupSite, $now);
            $this->em->persist($reservation);

            // Si personne n'attend déjà et qu'un exemplaire est libre : on le sert tout de suite,
            // d'abord sur le site de retrait, sinon depuis l'autre site (navette).
            if ($this->reservations->countWaiting($edition) === 0) {
                $copy = $this->copies->findFirstAvailable($edition, onlyAt: $pickupSite)
                    ?? $this->copies->findFirstAvailable($edition, excluding: $pickupSite);
                if ($copy) {
                    $this->dispatcher->serve($reservation, $copy, $copy->getCurrentSite());
                }
            }

            $this->em->flush();

            return $reservation;
        });
    }

    public function cancel(Reservation $reservation): void
    {
        $this->transactional(function () use ($reservation): void {
            if (!$reservation->getStatus()->isActive()) {
                throw new CirculationException('Cette réservation n\'est plus active.');
            }
            $previous = $reservation->getStatus();
            $reservation->close(ReservationStatus::ANNULEE, $this->clock->now());
            $this->em->flush();

            // Exemplaire déjà mis de côté : il passe au suivant de la file.
            // (En transit : il sera redistribué à sa réception, cf. TransferService.)
            if ($previous === ReservationStatus::PRETE && $copy = $reservation->getAssignedCopy()) {
                $this->dispatcher->dispatch($copy, $copy->getCurrentSite());
            }
            $this->em->flush();
        });
    }

    /** Fait expirer les mises de côté échues ; retourne le nombre de réservations expirées. */
    public function expireHolds(): int
    {
        $expired = $this->reservations->findExpiredHolds($this->clock->now());
        foreach ($expired as $reservation) {
            $this->transactional(function () use ($reservation): void {
                $reservation->close(ReservationStatus::EXPIREE, $this->clock->now());
                $this->em->flush();
                if ($copy = $reservation->getAssignedCopy()) {
                    $this->dispatcher->dispatch($copy, $copy->getCurrentSite());
                }
                $this->em->flush();
            });
        }

        return count($expired);
    }
}
