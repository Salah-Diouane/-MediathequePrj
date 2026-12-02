<?php

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Repository\SiteRepository;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\LoanService;
use App\Service\Circulation\TransferService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\HttpFoundation\Response;

class CopyCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly LoanService $loans,
        private readonly TransferService $transfers,
        private readonly SiteRepository $sites,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Exemplaire')->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'edition.isbn', 'edition.work.title', 'shelfMark'])
            ->setDefaultSort(['barcode' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status')->setChoices(self::statusChoices()))->add('homeSite')->add('currentSite');
    }

    public function configureActions(Actions $actions): Actions
    {
        $repaired = Action::new('repaired', 'Réparé', 'fa fa-screwdriver-wrench')
            ->linkToCrudAction('repaired')->renderAsForm()
            ->displayIf(fn (Copy $c) => $c->getStatus() === CopyStatus::EN_REPARATION);
        $rebalance = Action::new('rebalance', 'Transférer vers l\'autre site', 'fa fa-truck')
            ->linkToCrudAction('rebalance')->renderAsForm()
            ->askConfirmation('L\'exemplaire changera de site de rattachement. Confirmer ?')
            ->displayIf(fn (Copy $c) => $c->getStatus() === CopyStatus::DISPONIBLE);

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $repaired)->add(Crud::PAGE_DETAIL, $rebalance)
            ->add(Crud::PAGE_INDEX, $rebalance);
    }

    #[AdminRoute('/{entityId}/repare', name: 'repaired')]
    public function repaired(AdminContext $context): Response
    {
        /** @var Copy $copy */
        $copy = $context->getEntity()->getInstance();
        try {
            $this->addFlash('success', $this->loans->markRepaired($copy));
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_copy_index'));
    }

    #[AdminRoute('/{entityId}/transfert', name: 'rebalance')]
    public function rebalance(AdminContext $context): Response
    {
        /** @var Copy $copy */
        $copy = $context->getEntity()->getInstance();
        $target = current(array_filter($this->sites->findAll(), fn (Site $s) => $s->getId() !== $copy->getCurrentSite()->getId()));
        try {
            $this->transfers->rebalance($copy, $target);
            $this->addFlash('success', sprintf('Navette créée vers %s.', $target->getName()));
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_copy_index'));
    }

    public static function statusChoices(): array
    {
        return array_combine(array_map(fn ($c) => $c->label(), CopyStatus::cases()), CopyStatus::cases());
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('homeSite', 'Site de rattachement');
        yield AssociationField::new('currentSite', 'Localisation')->hideWhenCreating();
        yield ChoiceField::new('status', 'Statut')->setChoices(self::statusChoices())
            ->renderAsBadges([CopyStatus::DISPONIBLE->value => 'success', CopyStatus::EMPRUNTE->value => 'primary', CopyStatus::MIS_DE_COTE->value => 'warning', CopyStatus::EN_TRANSIT->value => 'info', CopyStatus::EN_REPARATION->value => 'secondary', CopyStatus::PERDU->value => 'danger', CopyStatus::RETIRE->value => 'dark'])
            ->setHelp('Modifiez le statut via le guichet de préférence : un changement manuel ne déclenche pas les règles (réservations, navettes).');
        yield TextField::new('shelfMark', 'Cote');
        yield MoneyField::new('replacementCost', 'Prix de remplacement')->setCurrency('EUR')->hideOnIndex();
        yield DateField::new('acquiredAt', 'Acquis le')->hideOnIndex();
        yield TextField::new('note', 'Note')->hideOnIndex();
    }
}
