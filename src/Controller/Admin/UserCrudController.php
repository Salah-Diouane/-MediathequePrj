<?php

namespace App\Controller\Admin;

use App\Entity\User;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[IsGranted(User::ROLE_ADMIN)]
class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Compte')->setEntityLabelInPlural('Comptes')
            ->setSearchFields(['email', 'displayName']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield EmailField::new('email', 'E-mail');
        yield TextField::new('displayName', 'Nom affiché');
        yield ChoiceField::new('roles', 'Rôles')->allowMultipleChoices()->renderExpanded()
            ->setChoices(['Adhérent' => User::ROLE_MEMBER, 'Bibliothécaire' => User::ROLE_LIBRARIAN, 'Administrateur' => User::ROLE_ADMIN]);
        yield AssociationField::new('site', 'Site de travail');
        yield TextField::new('plainPassword', 'Nouveau mot de passe')->setFormType(PasswordType::class)
            ->setFormTypeOption('mapped', false)->setRequired($pageName === Crud::PAGE_NEW)->onlyOnForms()
            ->setHelp('Laisser vide pour conserver le mot de passe actuel.');
    }

    public function persistEntity(EntityManagerInterface $em, $entity): void
    {
        $this->hashPassword($entity);
        parent::persistEntity($em, $entity);
    }

    public function updateEntity(EntityManagerInterface $em, $entity): void
    {
        $this->hashPassword($entity);
        parent::updateEntity($em, $entity);
    }

    private function hashPassword(User $user): void
    {
        $plain = $this->getContext()?->getRequest()->request->all('User')['plainPassword'] ?? null;
        if ($plain) {
            $user->setPassword($this->hasher->hashPassword($user, $plain));
        }
    }
}
