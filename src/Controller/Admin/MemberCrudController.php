<?php

namespace App\Controller\Admin;

use App\Entity\Member;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class MemberCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Member::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Adhérent')->setEntityLabelInPlural('Adhérents')
            ->setSearchFields(['cardNumber', 'firstName', 'lastName', 'email'])
            ->setDefaultSort(['lastName' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('plan')->add('homeSite')->add('suspended')->add('subscriptionEnd');
    }

    public function configureActions(Actions $actions): Actions
    {
        $desk = Action::new('desk', 'Guichet', 'fa fa-barcode')
            ->linkToUrl(fn (Member $m) => $this->generateUrl('admin_circulation_index', ['carte' => $m->getCardNumber()]));

        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->add(Crud::PAGE_INDEX, $desk)->add(Crud::PAGE_DETAIL, $desk);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('cardNumber', 'N° de carte');
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield EmailField::new('email', 'E-mail');
        yield TelephoneField::new('phone', 'Téléphone')->hideOnIndex();
        yield DateField::new('birthDate', 'Naissance')->hideOnIndex();
        yield AssociationField::new('plan', 'Formule');
        yield AssociationField::new('homeSite', 'Site d\'inscription');
        yield DateField::new('subscriptionStart', 'Début abonnement')->hideOnIndex();
        yield DateField::new('subscriptionEnd', 'Fin abonnement');
        yield BooleanField::new('suspended', 'Suspendu')->renderAsSwitch(false);
        yield MoneyField::new('unpaidPenaltiesTotal', 'Impayés')->setCurrency('EUR')->hideOnForm();
        yield AssociationField::new('user', 'Compte de connexion')->hideOnIndex();
        yield AssociationField::new('loans', 'Prêts')->onlyOnDetail();
    }
}
