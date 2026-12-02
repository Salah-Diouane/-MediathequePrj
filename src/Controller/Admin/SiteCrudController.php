<?php

namespace App\Controller\Admin;

use App\Entity\Site;
use App\Entity\User;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

#[IsGranted(User::ROLE_ADMIN)]
class SiteCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Site::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Site')->setEntityLabelInPlural('Sites');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('code', 'Code');
        yield TextField::new('name', 'Nom');
        yield TextField::new('address', 'Adresse');
        yield TextField::new('openingHours', 'Horaires');
    }
}
