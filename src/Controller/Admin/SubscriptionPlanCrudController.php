<?php

namespace App\Controller\Admin;

use App\Entity\SubscriptionPlan;
use App\Entity\User;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

#[IsGranted(User::ROLE_ADMIN)]
class SubscriptionPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return SubscriptionPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Formule')->setEntityLabelInPlural('Formules')
            ;
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('maxLoans', 'Prêts simultanés');
        yield IntegerField::new('loanDurationDays', 'Durée (jours)');
        yield IntegerField::new('maxRenewals', 'Prolongations');
        yield IntegerField::new('maxReservations', 'Réservations');
        yield MoneyField::new('annualFee', 'Cotisation annuelle')->setCurrency('EUR');
        yield MoneyField::new('dailyLateFee', 'Retard / jour')->setCurrency('EUR');
        yield MoneyField::new('lateFeeCap', 'Plafond retard')->setCurrency('EUR');
        yield BooleanField::new('active', 'Active');
    }
}
