<?php

namespace App\Controller\Admin;

use App\Entity\Site;
use App\Entity\User;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\LoanService;
use App\Service\Circulation\MemberEligibility;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Guichet : prêt et retour par code-barres, pour le site du bibliothécaire.
 */
#[IsGranted(User::ROLE_LIBRARIAN)]
#[AdminRoute('/guichet', name: 'circulation')]
class CirculationController extends AbstractController
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly CopyRepository $copies,
        private readonly MemberRepository $members,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly SiteRepository $sites,
        private readonly MemberEligibility $eligibility,
        private readonly ClockInterface $clock,
    ) {
    }

    #[AdminRoute('/', name: 'index')]
    public function index(Request $request): Response
    {
        $site = $this->currentSite($request);
        $member = null;
        if ($card = trim((string) $request->query->get('carte'))) {
            $member = $this->members->findOneBy(['cardNumber' => $card]);
            if (!$member) {
                $this->addFlash('danger', "Carte « $card » inconnue.");
            }
        }

        return $this->render('admin/circulation.html.twig', [
            'sites' => $this->sites->findAll(),
            'site' => $site,
            'member' => $member,
            'memberLoans' => $member ? $this->loans->findActiveForMember($member) : [],
            'memberReservations' => $member ? $this->reservations->findActiveForMember($member) : [],
            'blocking' => $member ? $this->eligibility->blockingReasons($member, $this->clock->now()) : [],
        ]);
    }

    #[AdminRoute('/pret', name: 'checkout', options: ['methods' => ['POST']])]
    public function checkout(Request $request): Response
    {
        $this->denyUnlessCsrf($request, 'circulation');
        $site = $this->currentSite($request);
        $card = trim((string) $request->request->get('carte'));
        $barcode = trim((string) $request->request->get('code'));
        $member = $this->members->findOneBy(['cardNumber' => $card]);
        $copy = $this->copies->findOneBy(['barcode' => $barcode]);

        if (!$member || !$copy) {
            $this->addFlash('danger', !$member ? "Carte « $card » inconnue." : "Code-barres « $barcode » inconnu.");
        } else {
            try {
                $loan = $this->loanService->checkout($member, $copy, $site);
                $this->addFlash('success', sprintf('Prêt enregistré : « %s » à rendre le %s.', $copy->getEdition()->getDisplayTitle(), $loan->getDueAt()->format('d/m/Y')));
            } catch (CirculationException $e) {
                $this->addFlash('danger', 'Prêt refusé : ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_circulation_index', ['site' => $site->getId(), 'carte' => $card]);
    }

    #[AdminRoute('/retour', name: 'checkin', options: ['methods' => ['POST']])]
    public function checkin(Request $request): Response
    {
        $this->denyUnlessCsrf($request, 'circulation');
        $site = $this->currentSite($request);
        $barcode = trim((string) $request->request->get('code'));
        $copy = $this->copies->findOneBy(['barcode' => $barcode]);
        if (!$copy) {
            $this->addFlash('danger', "Code-barres « $barcode » inconnu.");

            return $this->redirectToRoute('admin_circulation_index', ['site' => $site->getId()]);
        }

        $damaged = $request->request->getBoolean('abime');
        $fee = $damaged ? (int) round(((float) str_replace(',', '.', (string) $request->request->get('montant', '0'))) * 100) : null;
        try {
            $result = $this->loanService->checkin($copy, $site, $fee, $request->request->getBoolean('retirer'));
            $msg = sprintf('Retour de « %s » (%s). %s', $copy->getEdition()->getDisplayTitle(), $result->loan->getMember()->getFullName(), $result->outcome);
            if ($result->penalties) {
                $msg .= sprintf(' Pénalité(s) : %s €.', number_format($result->totalPenalties() / 100, 2, ',', ' '));
            }
            $this->addFlash($result->penalties ? 'warning' : 'success', $msg);
        } catch (CirculationException $e) {
            $this->addFlash('danger', 'Retour impossible : ' . $e->getMessage());
        }

        return $this->redirectToRoute('admin_circulation_index', ['site' => $site->getId()]);
    }

    private function currentSite(Request $request): Site
    {
        $id = $request->get('site');
        $site = $id ? $this->sites->find($id) : null;
        /** @var User $user */
        $user = $this->getUser();

        return $site ?? $user->getSite() ?? $this->sites->findOneBy([], ['id' => 'ASC']);
    }

    private function denyUnlessCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
