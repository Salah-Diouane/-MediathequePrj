<?php

namespace App\Tests;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Work;
use App\Service\Circulation\LoanService;
use App\Service\Circulation\ReservationService;
use App\Service\Circulation\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Base des tests de règles métier : vraie base MySQL (schéma créé une fois),
 * chaque test est annulé par DAMA, l'horloge est simulée.
 */
abstract class CirculationTestCase extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected EntityManagerInterface $em;
    protected LoanService $loans;
    protected ReservationService $reservations;
    protected TransferService $transfers;
    protected Site $nord;
    protected Site $sud;
    protected SubscriptionPlan $plan;
    private int $seq = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-03-02 10:00:00');
        $c = static::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->loans = $c->get(LoanService::class);
        $this->reservations = $c->get(ReservationService::class);
        $this->transfers = $c->get(TransferService::class);

        $this->nord = (new Site())->setCode('NORD')->setName('Médiathèque Nord');
        $this->sud = (new Site())->setCode('SUD')->setName('Médiathèque Sud');
        // Formule de test : 2 prêts, 14 jours, 1 prolongation, 2 réservations, 0,20 €/jour plafonné à 3 €
        $this->plan = (new SubscriptionPlan())->setName('Test')->setMaxLoans(2)->setLoanDurationDays(14)
            ->setMaxRenewals(1)->setMaxReservations(2)->setDailyLateFee(20)->setLateFeeCap(300);
        $this->em->persist($this->nord);
        $this->em->persist($this->sud);
        $this->em->persist($this->plan);
        $this->em->flush();
    }

    protected function member(?Site $site = null, ?SubscriptionPlan $plan = null): Member
    {
        $n = ++$this->seq;
        $m = (new Member())->setCardNumber('T' . $n)->setFirstName('Adhérent')->setLastName('N' . $n)
            ->setPlan($plan ?? $this->plan)->setHomeSite($site ?? $this->nord)
            ->setSubscriptionStart(new \DateTimeImmutable('2026-01-01'))
            ->setSubscriptionEnd(new \DateTimeImmutable('2026-12-31'));
        $this->em->persist($m);
        $this->em->flush();

        return $m;
    }

    protected function edition(string $title = 'Le Petit Prince'): Edition
    {
        $w = (new Work())->setTitle($title);
        $e = (new Edition())->setWork($w);
        $this->em->persist($w);
        $this->em->persist($e);
        $this->em->flush();

        return $e;
    }

    protected function copy(Edition $edition, ?Site $site = null): Copy
    {
        $c = (new Copy())->setEdition($edition)->setBarcode('B' . (++$this->seq))
            ->setHomeSite($site ?? $this->nord)->setReplacementCost(1890);
        $edition->getCopies()->add($c);
        $this->em->persist($c);
        $this->em->flush();

        return $c;
    }

    protected function travel(string $modifier): void
    {
        static::mockTime(\Symfony\Component\Clock\Clock::get()->now()->modify($modifier));
    }
}
