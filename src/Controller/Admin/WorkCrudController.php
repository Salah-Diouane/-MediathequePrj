<?php

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Enum\DocumentType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Œuvre')->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title', 'originalTitle', 'genre', 'contributions.contributor.name'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type')->setChoices(array_combine(array_map(fn ($c) => $c->label(), DocumentType::cases()), DocumentType::cases())))->add('genre');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', 'Titre');
        yield TextField::new('originalTitle', 'Titre original')->hideOnIndex();
        yield ChoiceField::new('type', 'Type')->setChoices(array_combine(array_map(fn ($c) => $c->label(), DocumentType::cases()), DocumentType::cases()))
            ->formatValue(fn ($v) => $v?->label());
        yield TextField::new('creatorsLabel', 'Créateurs')->onlyOnIndex();
        yield TextField::new('genre', 'Genre');
        yield IntegerField::new('firstPublicationYear', 'Année')->setFormTypeOption('required', false);
        yield TextField::new('originalLanguage', 'Langue orig.')->hideOnIndex();
        yield CollectionField::new('contributions', 'Auteurs / créateurs')->useEntryCrudForm(ContributionCrudController::class)->hideOnIndex();
        yield AssociationField::new('editions', 'Éditions')->onlyOnIndex();
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
        yield TextField::new('openLibraryKey', 'Clé Open Library')->hideOnIndex();
    }
}
