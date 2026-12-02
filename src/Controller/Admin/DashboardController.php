<?php

namespace App\Controller\Admin;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Repository\LoanRepository;
use App\Service\Stats\StatsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly StatsService $stats,
        private readonly LoanRepository $loans,
        private readonly ClockInterface $clock,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'kpis' => $this->stats->kpis(),
            'overdue' => array_slice($this->loans->findOverdue($this->clock->now()), 0, 10),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèques — back-office')
            ->setLocales(['fr'])
            ->renderContentMaximized();
    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setDateFormat('dd/MM/yyyy')
            ->setPaginatorPageSize(30);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('css/admin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');
        yield MenuItem::linkToRoute('Guichet (prêt / retour)', 'fa fa-barcode', 'admin_circulation_index');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkToCrud('Œuvres', 'fa fa-book', Work::class);
        yield MenuItem::linkToCrud('Éditions', 'fa fa-book-open', Edition::class);
        yield MenuItem::linkToCrud('Exemplaires', 'fa fa-barcode', Copy::class);
        yield MenuItem::linkToCrud('Contributeurs', 'fa fa-user-pen', Contributor::class);
        yield MenuItem::linkToRoute('Import ISBN (Open Library)', 'fa fa-cloud-arrow-down', 'admin_isbn_import_index');

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkToCrud('Adhérents', 'fa fa-id-card', Member::class);
        yield MenuItem::linkToCrud('Formules', 'fa fa-tags', SubscriptionPlan::class)->setPermission(User::ROLE_ADMIN);

        yield MenuItem::section('Circulation');
        yield MenuItem::linkToCrud('Prêts', 'fa fa-right-left', Loan::class);
        yield MenuItem::linkToCrud('Réservations', 'fa fa-hourglass-half', Reservation::class);
        yield MenuItem::linkToCrud('Navettes', 'fa fa-truck', Transfer::class);
        yield MenuItem::linkToCrud('Pénalités', 'fa fa-coins', Penalty::class);
        yield MenuItem::linkToRoute('Statistiques', 'fa fa-chart-column', 'admin_stats_index');

        yield MenuItem::section('Administration')->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkToCrud('Sites', 'fa fa-building', Site::class)->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkToCrud('Comptes', 'fa fa-users-gear', User::class)->setPermission(User::ROLE_ADMIN);

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Catalogue public', 'fa fa-globe', 'app_catalogue');
        yield MenuItem::linkToLogout('Déconnexion', 'fa fa-right-from-bracket');
    }
}
