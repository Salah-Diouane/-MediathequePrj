<?php

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\LoanService;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les prêts se créent au guichet (règles métier) : pas de création/édition libre ici.
 */
class LoanCrudController extends AbstractCrudController
{
    public function __construct(private readonly LoanService $loans, private readonly ClockInterface $clock)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Prêt')->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'member.cardNumber', 'member.lastName', 'copy.edition.work.title'])
            ->setDefaultSort(['loanedAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('returnedAt')->add('dueAt')->add('loanSite')->add('lost');
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $qb = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // Par défaut : prêts en cours uniquement (?tous=1 pour l'historique complet)
        if (!$this->container->get('request_stack')->getCurrentRequest()?->query->getBoolean('tous') && !$filters->count()) {
            $qb->andWhere('entity.returnedAt IS NULL');
        }

        return $qb;
    }

    public function configureActions(Actions $actions): Actions
    {
        $isActive = fn (Loan $l) => $l->isActive();
        $renew = Action::new('renew', 'Prolonger', 'fa fa-calendar-plus')->linkToCrudAction('renew')->renderAsForm()->displayIf($isActive);
        $checkin = Action::new('checkin', 'Retour', 'fa fa-rotate-left')->linkToCrudAction('checkin')->renderAsForm()->displayIf($isActive);
        $lost = Action::new('lost', 'Déclarer perdu', 'fa fa-circle-exclamation')->linkToCrudAction('lost')->renderAsForm()
            ->askConfirmation('Le prix de remplacement sera facturé à l\'adhérent. Confirmer ?')->displayIf($isActive);
        $all = Action::new('all', 'Afficher l\'historique complet', 'fa fa-clock-rotate-left')
            ->linkToUrl(fn () => $this->generateUrl('admin_loan_index', ['tous' => 1]))->createAsGlobalAction();

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $renew)->add(Crud::PAGE_INDEX, $checkin)->add(Crud::PAGE_INDEX, $lost)->add(Crud::PAGE_INDEX, $all)
            ->add(Crud::PAGE_DETAIL, $renew)->add(Crud::PAGE_DETAIL, $checkin)->add(Crud::PAGE_DETAIL, $lost);
    }

    #[AdminRoute('/{entityId}/prolonger', name: 'renew')]
    public function renew(AdminContext $context): Response
    {
        return $this->run($context, function (Loan $loan) {
            $this->loans->renew($loan);

            return sprintf('Prêt prolongé jusqu\'au %s.', $loan->getDueAt()->format('d/m/Y'));
        });
    }

    #[AdminRoute('/{entityId}/retour', name: 'checkin')]
    public function checkin(AdminContext $context): Response
    {
        return $this->run($context, function (Loan $loan) {
            $user = $this->getUser();
            $site = $user?->getSite() ?? $loan->getLoanSite();
            $r = $this->loans->checkin($loan->getCopy(), $site);

            return 'Retour enregistré à ' . $site->getName() . '. ' . $r->outcome . ($r->penalties ? sprintf(' Pénalité : %s €.', number_format($r->totalPenalties() / 100, 2, ',', ' ')) : '');
        });
    }

    #[AdminRoute('/{entityId}/perdu', name: 'lost')]
    public function lost(AdminContext $context): Response
    {
        return $this->run($context, function (Loan $loan) {
            $r = $this->loans->declareLost($loan);

            return sprintf('Exemplaire déclaré perdu. %s € facturés.', number_format($r->totalPenalties() / 100, 2, ',', ' '));
        });
    }

    private function run(AdminContext $context, callable $operation): Response
    {
        try {
            $this->addFlash('success', $operation($context->getEntity()->getInstance()));
        } catch (CirculationException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin_loan_index'));
    }

    public function configureFields(string $pageName): iterable
    {
        $now = $this->clock->now();
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('loanSite', 'Site');
        yield DateTimeField::new('loanedAt', 'Emprunté le');
        yield DateTimeField::new('dueAt', 'Échéance')
            ->formatValue(fn ($v, Loan $l) => $v?->format('d/m/Y') . ($l->isOverdue($now) ? ' ⚠ retard ' . $l->getDaysLate($now) . ' j' : ''));
        yield DateTimeField::new('returnedAt', 'Rendu le');
        yield AssociationField::new('returnSite', 'Rendu à')->hideOnIndex();
        yield IntegerField::new('renewalCount', 'Prol.');
        yield BooleanField::new('lost', 'Perdu')->renderAsSwitch(false)->hideOnIndex();
    }
}
