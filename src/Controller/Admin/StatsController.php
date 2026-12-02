<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\Stats\StatsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_LIBRARIAN)]
#[AdminRoute('/statistiques', name: 'stats')]
class StatsController extends AbstractController
{
    public function __construct(private readonly StatsService $stats)
    {
    }

    #[AdminRoute('/', name: 'index')]
    public function index(Request $request): Response
    {
        $months = max(1, min(36, $request->query->getInt('mois', 12)));

        return $this->render('admin/stats.html.twig', [
            'months' => $months,
            'kpis' => $this->stats->kpis(),
            'rotation' => $this->stats->rotation($months),
            'top' => $this->stats->mostBorrowed(15, $months),
            'never' => $this->stats->neverBorrowed(),
            'perMonth' => $this->stats->loansPerMonth(),
        ]);
    }
}
