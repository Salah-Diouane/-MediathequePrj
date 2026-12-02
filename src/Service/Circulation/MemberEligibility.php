<?php

namespace App\Service\Circulation;

use App\Entity\Member;
use App\Repository\LoanRepository;

/**
 * Conditions communes pour emprunter, prolonger ou réserver.
 */
class MemberEligibility
{
    public function __construct(
        private readonly LoanRepository $loans,
        private readonly LibraryPolicy $policy,
    ) {
    }

    /** @return list<string> motifs de blocage (vide = autorisé) */
    public function blockingReasons(Member $member, \DateTimeImmutable $now, bool $checkOverdue = true): array
    {
        $reasons = [];
        if (!$member->isSubscriptionValid($now)) {
            $reasons[] = sprintf('Abonnement expiré depuis le %s.', $member->getSubscriptionEnd()->format('d/m/Y'));
        }
        if ($member->isSuspended()) {
            $reasons[] = 'Compte suspendu par la médiathèque.';
        }
        $debt = $member->getUnpaidPenaltiesTotal();
        if ($debt >= $this->policy->blockingDebt) {
            $reasons[] = sprintf('Pénalités impayées : %s € (seuil de blocage %s €).', number_format($debt / 100, 2, ',', ' '), number_format($this->policy->blockingDebt / 100, 2, ',', ' '));
        }
        if ($checkOverdue && $this->loans->hasOverdueForMember($member, $now)) {
            $reasons[] = 'Au moins un document est en retard : il doit être rendu d\'abord.';
        }

        return $reasons;
    }

    public function assertCanBorrow(Member $member, \DateTimeImmutable $now): void
    {
        $reasons = $this->blockingReasons($member, $now);
        if ($reasons) {
            throw new CirculationException(implode(' ', $reasons));
        }
    }
}
