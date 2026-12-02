<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\LoanService;
use App\Service\Circulation\MemberEligibility;
use App\Service\Circulation\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace adhérent : prêts en cours (prolongation), réservations (annulation), historique, pénalités.
 */
#[IsGranted(User::ROLE_MEMBER)]
#[Route('/mon-espace')]
class MemberSpaceController extends AbstractController
{
    #[Route('', name: 'member_space')]
    public function index(LoanRepository $loans, ReservationRepository $reservations, MemberEligibility $eligibility, ClockInterface $clock): Response
    {
        $member = $this->member();
        $active = $reservations->findActiveForMember($member);

        return $this->render('member/index.html.twig', [
            'member' => $member,
            'loans' => $loans->findActiveForMember($member),
            'reservations' => $active,
            'positions' => array_combine(array_map(fn (Reservation $r) => $r->getId(), $active), array_map(fn (Reservation $r) => $reservations->queuePosition($r), $active)) ?: [],
            'history' => $loans->findHistoryForMember($member, 50),
            'penalties' => $member->getPenalties(),
            'blocking' => $eligibility->blockingReasons($member, $clock->now()),
            'now' => $clock->now(),
        ]);
    }

    #[Route('/pret/{id}/prolonger', name: 'member_renew', methods: ['POST'])]
    public function renew(Loan $loan, Request $request, LoanService $service): Response
    {
        $this->assertOwner($loan->getMember(), $request, 'renew' . $loan->getId());
        try {
            $service->renew($loan);
            $this->addFlash('success', sprintf('« %s » prolongé jusqu\'au %s.', $loan->getCopy()->getEdition()->getDisplayTitle(), $loan->getDueAt()->format('d/m/Y')));
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('member_space');
    }

    #[Route('/reservation/{id}/annuler', name: 'member_cancel', methods: ['POST'])]
    public function cancel(Reservation $reservation, Request $request, ReservationService $service): Response
    {
        $this->assertOwner($reservation->getMember(), $request, 'cancel' . $reservation->getId());
        try {
            $service->cancel($reservation);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('member_space');
    }

    private function member(): Member
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user->getMember() ?? throw $this->createAccessDeniedException('Ce compte n\'est relié à aucune fiche adhérent.');
    }

    private function assertOwner(Member $owner, Request $request, string $tokenId): void
    {
        if ($owner->getId() !== $this->member()->getId() || !$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
