<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

class EditionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Édition')->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['title', 'work.title', 'isbn', 'publisher', 'collectionName'])
            ->setDefaultSort(['id' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('publisher')->add('publicationYear')->add('work');
    }

    public function configureFields(string $pageName): iterable
    {
        yield ImageField::new('coverUrl', 'Couv.')->onlyOnIndex();
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield TextField::new('title', 'Titre de l\'édition')->setHelp('Si différent du titre de l\'œuvre.')->hideOnIndex();
        yield TextField::new('isbn', 'ISBN');
        yield TextField::new('publisher', 'Éditeur');
        yield IntegerField::new('publicationYear', 'Année');
        yield TextField::new('collectionName', 'Collection')->hideOnIndex();
        yield TextField::new('language', 'Langue')->hideOnIndex();
        yield IntegerField::new('pageCount', 'Pages')->hideOnIndex();
        yield IntegerField::new('duration', 'Durée (min)')->hideOnIndex();
        yield TextField::new('ean', 'EAN')->hideOnIndex();
        yield UrlField::new('coverUrl', 'URL couverture')->hideOnIndex();
        yield CollectionField::new('contributions', 'Traducteurs / illustrateurs')->useEntryCrudForm(ContributionCrudController::class)->hideOnIndex();
        yield AssociationField::new('copies', 'Exemplaires')->onlyOnIndex();
        yield ArrayField::new('missingFields', 'À compléter')->hideOnForm();
    }
}
