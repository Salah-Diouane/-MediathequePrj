<?php

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\User;
use App\Enum\DocumentType;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catalogue public : recherche, fiche document avec disponibilités par site, réservation.
 */
class CatalogueController extends AbstractController
{
    #[Route('/', name: 'app_catalogue')]
    public function index(Request $request, EditionRepository $editions, SiteRepository $sites): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $type = DocumentType::tryFrom((string) $request->query->get('type'));
        $siteId = $request->query->getInt('site') ?: null;
        $results = $editions->search($request->query->get('q'), $type, $siteId, $request->query->getBoolean('dispo'), $page);

        return $this->render('catalogue/index.html.twig', [
            'results' => $results,
            'total' => count($results),
            'page' => $page,
            'pages' => max(1, (int) ceil(count($results) / 20)),
            'types' => DocumentType::cases(),
            'sites' => $sites->findAll(),
        ]);
    }

    #[Route('/document/{id}', name: 'app_document', requirements: ['id' => '\d+'])]
    public function show(Edition $edition, CopyRepository $copies, ReservationRepository $reservations, SiteRepository $sites): Response
    {
        $member = $this->getMember();

        return $this->render('catalogue/show.html.twig', [
            'edition' => $edition,
            'availability' => $copies->availabilityBySite($edition),
            'waiting' => $reservations->countWaiting($edition),
            'myReservation' => $member ? $reservations->findActiveForMemberAndEdition($member, $edition) : null,
            'sites' => $sites->findAll(),
            'member' => $member,
        ]);
    }

    #[Route('/document/{id}/reserver', name: 'app_document_reserve', methods: ['POST'])]
    #[IsGranted(User::ROLE_MEMBER)]
    public function reserve(Edition $edition, Request $request, ReservationService $service, SiteRepository $sites): Response
    {
        if (!$this->isCsrfTokenValid('reserve' . $edition->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $member = $this->getMember() ?? throw $this->createAccessDeniedException('Compte sans fiche adhérent.');
        $site = $sites->find($request->request->getInt('site')) ?? $member->getHomeSite();
        try {
            $reservation = $service->reserve($member, $edition, $site);
            $this->addFlash('success', match ($reservation->getStatus()->value) {
                'prete' => sprintf('Document mis de côté pour vous à %s jusqu\'au %s.', $site->getName(), $reservation->getHoldUntil()->format('d/m/Y')),
                'en_transit' => sprintf('Un exemplaire est envoyé vers %s : vous serez prévenu à son arrivée.', $site->getName()),
                default => 'Réservation enregistrée : vous êtes dans la file d\'attente.',
            });
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_document', ['id' => $edition->getId()]);
    }

    private function getMember(): ?\App\Entity\Member
    {
        $user = $this->getUser();

        return $user instanceof User ? $user->getMember() : null;
    }
}
