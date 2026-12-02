<?php

namespace App\Controller\Admin;

use App\Entity\Contribution;
use App\Enum\ContributorRole;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** Utilisé uniquement comme sous-formulaire (CollectionField) des œuvres et éditions. */
class ContributionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contribution::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle')->setChoices(array_combine(array_map(fn ($c) => $c->label(), ContributorRole::cases()), ContributorRole::cases()));
        yield IntegerField::new('position', 'Ordre');
    }
}
