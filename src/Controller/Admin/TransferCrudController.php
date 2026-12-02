<?php

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Service\Circulation\CirculationException;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Navettes : créées automatiquement (réservations, retours) ou depuis la fiche exemplaire.
 */
class TransferCrudController extends AbstractCrudController
{
    public function __construct(private readonly TransferService $transfers)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Navette')->setEntityLabelInPlural('Navettes')
            ->setSearchFields(['copy.barcode', 'copy.edition.work.title'])
            ->setDefaultSort(['status' => 'ASC', 'sentAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status')->setChoices(array_combine(array_map(fn ($c) => $c->label(), TransferStatus::cases()), TransferStatus::cases())))->add('toSite');
    }

    public function configureActions(Actions $actions): Actions
    {
        $receive = Action::new('receive', 'Réceptionner', 'fa fa-box-open')->linkToCrudAction('receive')->renderAsForm()
            ->displayIf(fn (Transfer $t) => $t->getStatus() === TransferStatus::EN_COURS);

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE)->add(Crud::PAGE_INDEX, $receive);
    }

    #[AdminRoute('/{entityId}/reception', name: 'receive')]
    public function receive(AdminContext $context): Response
    {
        try {
            $this->addFlash('success', 'Navette réceptionnée. ' . $this->transfers->receive($context->getEntity()->getInstance()));
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_transfer_index'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('fromSite', 'De');
        yield AssociationField::new('toSite', 'Vers');
        yield ChoiceField::new('reason', 'Motif')->setChoices(array_combine(array_map(fn ($c) => $c->label(), TransferReason::cases()), TransferReason::cases()));
        yield ChoiceField::new('status', 'Statut')->setChoices(array_combine(array_map(fn ($c) => $c->label(), TransferStatus::cases()), TransferStatus::cases()))
            ->renderAsBadges(['en_cours' => 'warning', 'recu' => 'success', 'annule' => 'dark']);
        yield AssociationField::new('reservation', 'Réservation');
        yield DateTimeField::new('sentAt', 'Envoyé le');
        yield DateTimeField::new('receivedAt', 'Reçu le');
    }
}
