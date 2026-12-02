<?php

namespace App\Service\Circulation;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Prêts, retours, prolongations, pertes et dégradations.
 * Chaque opération s'exécute dans une transaction avec verrou sur l'exemplaire.
 */
class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly MemberEligibility $eligibility,
        private readonly CopyDispatcher $dispatcher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function checkout(Member $member, Copy $copy, Site $site): Loan
    {
        return $this->em->wrapInTransaction(function () use ($member, $copy, $site): Loan {
            $this->lock($copy);
            $now = $this->clock->now();
            $plan = $member->getPlan();

            $this->eligibility->assertCanBorrow($member, $now);
            if ($this->loans->countActiveForMember($member) >= $plan->getMaxLoans()) {
                throw new CirculationException(sprintf('Limite de %d prêts simultanés atteinte (formule « %s »).', $plan->getMaxLoans(), $plan->getName()));
            }

            $edition = $copy->getEdition();
            $ownReservation = $this->reservations->findActiveForMemberAndEdition($member, $edition);

            if ($copy->getStatus() === CopyStatus::MIS_DE_COTE) {
                $held = $this->reservations->findReadyForCopy($copy);
                if (!$held || $held->getMember()->getId() !== $member->getId()) {
                    throw new CirculationException('Cet exemplaire est mis de côté pour un autre adhérent.');
                }
                $ownReservation = $held;
            } elseif ($copy->getStatus() !== CopyStatus::DISPONIBLE) {
                throw new CirculationException(sprintf('Exemplaire non empruntable (statut : %s).', $copy->getStatus()->label()));
            }
            if ($copy->getCurrentSite()->getId() !== $site->getId()) {
                throw new CirculationException(sprintf('Cet exemplaire est actuellement localisé à %s.', $copy->getCurrentSite()->getName()));
            }

            if ($ownReservation) {
                $wasReady = $ownReservation->getStatus() === ReservationStatus::PRETE;
                $other = $ownReservation->getAssignedCopy();
                $ownReservation->close(ReservationStatus::HONOREE, $now);
                // Il emprunte un autre exemplaire que celui mis de côté pour lui : ce dernier passe au suivant.
                // (Un exemplaire encore en transit sera redistribué à sa réception.)
                if ($wasReady && $other && $other->getId() !== $copy->getId()) {
                    $this->dispatcher->dispatch($other, $other->getCurrentSite());
                }
            }

            $due = $now->modify(sprintf('+%d days', $plan->getLoanDurationDays()))->setTime(23, 59, 59);
            $loan = new Loan($copy, $member, $site, $now, $due);
            $copy->setStatus(CopyStatus::EMPRUNTE);
            $this->em->persist($loan);
            $this->em->flush();

            return $loan;
        });
    }

    /**
     * Retour d'un exemplaire sur un site. Si $damageFee est fourni, l'exemplaire est
     * déclaré abîmé : il part en réparation (ou est retiré) au lieu d'être redistribué.
     */
    public function checkin(Copy $copy, Site $site, ?int $damageFee = null, bool $withdraw = false): ReturnResult
    {
        return $this->em->wrapInTransaction(function () use ($copy, $site, $damageFee, $withdraw): ReturnResult {
            $this->lock($copy);
            $loan = $this->loans->findActiveForCopy($copy);
            if (!$loan) {
                throw new CirculationException('Aucun prêt en cours pour cet exemplaire.');
            }
            $now = $this->clock->now();
            $loan->setReturnedAt($now)->setReturnSite($site);

            $penalties = [];
            if ($late = $this->createLateFee($loan, $now)) {
                $penalties[] = $late;
            }

            if ($damageFee !== null) {
                $penalties[] = $this->addPenalty($loan, PenaltyType::DEGRADATION, $damageFee, 'Dégradation : ' . $copy->getEdition()->getDisplayTitle());
                $copy->setCurrentSite($site);
                $copy->setStatus($withdraw ? CopyStatus::RETIRE : CopyStatus::EN_REPARATION);
                $outcome = $withdraw ? 'Exemplaire retiré du fonds.' : 'Exemplaire envoyé en réparation.';
            } else {
                $outcome = $this->dispatcher->dispatch($copy, $site);
            }

            $this->em->flush();

            return new ReturnResult($loan, $penalties, $outcome);
        });
    }

    public function renew(Loan $loan): Loan
    {
        return $this->em->wrapInTransaction(function () use ($loan): Loan {
            $now = $this->clock->now();
            $member = $loan->getMember();
            $plan = $member->getPlan();

            if (!$loan->isActive()) {
                throw new CirculationException('Ce prêt est déjà clos.');
            }
            if ($loan->isOverdue($now)) {
                throw new CirculationException('Un document en retard ne peut pas être prolongé : merci de le rapporter.');
            }
            if ($loan->getRenewalCount() >= $plan->getMaxRenewals()) {
                throw new CirculationException(sprintf('Nombre maximal de prolongations atteint (%d).', $plan->getMaxRenewals()));
            }
            if ($this->reservations->countWaiting($loan->getCopy()->getEdition()) > 0) {
                throw new CirculationException('Prolongation impossible : d\'autres adhérents attendent ce document.');
            }
            $reasons = $this->eligibility->blockingReasons($member, $now, checkOverdue: false);
            if ($reasons) {
                throw new CirculationException(implode(' ', $reasons));
            }

            $loan->setDueAt($loan->getDueAt()->modify(sprintf('+%d days', $plan->getLoanDurationDays())));
            $loan->setRenewalCount($loan->getRenewalCount() + 1);
            $this->em->flush();

            return $loan;
        });
    }

    /** Perte déclarée : le prêt est clos, le prix de remplacement et le retard échu sont facturés. */
    public function declareLost(Loan $loan): ReturnResult
    {
        return $this->em->wrapInTransaction(function () use ($loan): ReturnResult {
            if (!$loan->isActive()) {
                throw new CirculationException('Ce prêt est déjà clos.');
            }
            $copy = $loan->getCopy();
            $this->lock($copy);
            $now = $this->clock->now();
            $loan->setReturnedAt($now)->setLost(true);
            $penalties = [];
            if ($late = $this->createLateFee($loan, $now)) {
                $penalties[] = $late;
            }
            $penalties[] = $this->addPenalty($loan, PenaltyType::PERTE, $copy->getReplacementCost(), 'Perte : ' . $copy->getEdition()->getDisplayTitle());
            $copy->setStatus(CopyStatus::PERDU);
            $this->em->flush();

            return new ReturnResult($loan, $penalties, 'Exemplaire déclaré perdu.');
        });
    }

    /** Fin de réparation : l'exemplaire revient dans le circuit (et peut servir une réservation). */
    public function markRepaired(Copy $copy): string
    {
        return $this->em->wrapInTransaction(function () use ($copy): string {
            if ($copy->getStatus() !== CopyStatus::EN_REPARATION) {
                throw new CirculationException('Cet exemplaire n\'est pas en réparation.');
            }
            $outcome = $this->dispatcher->dispatch($copy, $copy->getCurrentSite());
            $this->em->flush();

            return $outcome;
        });
    }

    public function payPenalty(Penalty $penalty): void
    {
        if ($penalty->isPaid()) {
            throw new CirculationException('Pénalité déjà réglée.');
        }
        $penalty->setPaidAt($this->clock->now());
        $this->em->flush();
    }

    /** Montant du retard : jours entamés × tarif de la formule, plafonné. */
    public function computeLateFee(Loan $loan, \DateTimeImmutable $at): int
    {
        $plan = $loan->getMember()->getPlan();

        return min($loan->getDaysLate($at) * $plan->getDailyLateFee(), $plan->getLateFeeCap());
    }

    private function createLateFee(Loan $loan, \DateTimeImmutable $now): ?Penalty
    {
        $amount = $this->computeLateFee($loan, $now);
        if ($amount <= 0) {
            return null;
        }

        return $this->addPenalty($loan, PenaltyType::RETARD, $amount, sprintf('Retard de %d jour(s) : %s', $loan->getDaysLate($now), $loan->getCopy()->getEdition()->getDisplayTitle()));
    }

    private function addPenalty(Loan $loan, PenaltyType $type, int $amount, string $label): Penalty
    {
        $penalty = new Penalty($loan->getMember(), $type, $amount, $label, $this->clock->now(), $loan);
        $this->em->persist($penalty);

        return $penalty;
    }

    private function lock(Copy $copy): void
    {
        if ($copy->getId()) {
            $this->em->lock($copy, LockMode::PESSIMISTIC_WRITE);
        }
    }
}
