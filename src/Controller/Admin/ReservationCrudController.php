<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\ReservationService;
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

class ReservationCrudController extends AbstractCrudController
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Réservation')->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['member.lastName', 'member.cardNumber', 'edition.work.title'])
            ->setDefaultSort(['createdAt' => 'ASC']);
    }

    public static function statusChoices(): array
    {
        return array_combine(array_map(fn ($c) => $c->label(), ReservationStatus::cases()), ReservationStatus::cases());
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status')->setChoices(self::statusChoices()))->add('pickupSite');
    }

    public function configureActions(Actions $actions): Actions
    {
        $cancel = Action::new('cancel', 'Annuler', 'fa fa-ban')->linkToCrudAction('cancel')->renderAsForm()
            ->askConfirmation('Annuler cette réservation ?')
            ->displayIf(fn (Reservation $r) => $r->getStatus()->isActive());

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, $cancel)->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    #[AdminRoute('/{entityId}/annuler', name: 'cancel')]
    public function cancel(AdminContext $context): Response
    {
        try {
            $this->reservations->cancel($context->getEntity()->getInstance());
            $this->addFlash('success', 'Réservation annulée.');
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_reservation_index'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Document');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('pickupSite', 'Retrait à');
        yield ChoiceField::new('status', 'Statut')->setChoices(self::statusChoices())
            ->renderAsBadges(['en_attente' => 'secondary', 'en_transit' => 'info', 'prete' => 'warning', 'honoree' => 'success', 'annulee' => 'dark', 'expiree' => 'danger']);
        yield DateTimeField::new('createdAt', 'Réservé le');
        yield AssociationField::new('assignedCopy', 'Exemplaire attribué');
        yield DateTimeField::new('holdUntil', 'Mis de côté jusqu\'au');
    }
}
