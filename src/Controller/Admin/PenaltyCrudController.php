<?php

namespace App\Controller\Admin;

use App\Entity\Penalty;
use App\Enum\PenaltyType;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\LoanService;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;

class PenaltyCrudController extends AbstractCrudController
{
    public function __construct(private readonly LoanService $loans)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Pénalité')->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['member.lastName', 'member.cardNumber', 'label'])
            ->setDefaultSort(['paidAt' => 'ASC', 'createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('paidAt')->add('member');
    }

    public function configureActions(Actions $actions): Actions
    {
        $pay = Action::new('pay', 'Encaisser', 'fa fa-cash-register')->linkToCrudAction('pay')->renderAsForm()
            ->displayIf(fn (Penalty $p) => !$p->isPaid());

        return $actions->disable(Action::NEW, Action::EDIT)->add(Crud::PAGE_INDEX, $pay)
            ->setPermission(Action::DELETE, 'ROLE_ADMIN');
    }

    #[AdminRoute('/{entityId}/encaisser', name: 'pay')]
    public function pay(AdminContext $context): Response
    {
        try {
            $this->loans->payPenalty($context->getEntity()->getInstance());
            $this->addFlash('success', 'Paiement enregistré.');
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_penalty_index'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('member', 'Adhérent');
        yield ChoiceField::new('type', 'Type')->setChoices(array_combine(array_map(fn ($c) => $c->label(), PenaltyType::cases()), PenaltyType::cases()));
        yield TextField::new('label', 'Motif');
        yield MoneyField::new('amount', 'Montant')->setCurrency('EUR');
        yield DateTimeField::new('createdAt', 'Le');
        yield DateTimeField::new('paidAt', 'Payée le');
    }
}
