<?php

namespace App\Tests\Service;

use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Repository\ReservationRepository;
use App\Tests\CirculationTestCase;

class ReservationServiceTest extends CirculationTestCase
{
    public function testFirstReserverIsServedOnReturn(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition);
        $this->loans->checkout($this->member(), $copy, $this->nord);

        $first = $this->reservations->reserve($this->member(), $edition);
        $this->travel('+1 hour');
        $second = $this->reservations->reserve($this->member(), $edition);

        $repo = static::getContainer()->get(ReservationRepository::class);
        self::assertSame(1, $repo->queuePosition($first));
        self::assertSame(2, $repo->queuePosition($second));

        $this->loans->checkin($copy, $this->nord);
        self::assertSame(ReservationStatus::PRETE, $first->getStatus());
        self::assertSame(CopyStatus::MIS_DE_COTE, $copy->getStatus());
        self::assertSame('2026-03-09', $first->getHoldUntil()->format('Y-m-d'), 'mise de côté 7 jours');
        self::assertSame(ReservationStatus::EN_ATTENTE, $second->getStatus());
    }

    public function testHeldCopyCanOnlyBeBorrowedByItsReserver(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition);
        $reserver = $this->member();
        $reservation = $this->reservations->reserve($reserver, $edition); // exemplaire libre : mis de côté immédiatement
        self::assertSame(ReservationStatus::PRETE, $reservation->getStatus());

        try {
            $this->loans->checkout($this->member(), $copy, $this->nord);
            self::fail('Un autre adhérent ne doit pas pouvoir emprunter un exemplaire mis de côté');
        } catch (\DomainException $e) {
            self::assertStringContainsString('mis de côté pour un autre', $e->getMessage());
        }

        $this->loans->checkout($reserver, $copy, $this->nord);
        self::assertSame(ReservationStatus::HONOREE, $reservation->getStatus());
    }

    public function testReservationOfCopyOnOtherSiteTriggersTransfer(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, $this->sud);

        $reservation = $this->reservations->reserve($this->member($this->nord), $edition, $this->nord);
        self::assertSame(ReservationStatus::EN_TRANSIT, $reservation->getStatus());
        self::assertSame(CopyStatus::EN_TRANSIT, $copy->getStatus());

        $transfer = $this->em->getRepository(Transfer::class)->findOneBy(['copy' => $copy]);
        self::assertSame($this->nord, $transfer->getToSite());

        $this->transfers->receive($transfer);
        self::assertSame(TransferStatus::RECU, $transfer->getStatus());
        self::assertSame(ReservationStatus::PRETE, $reservation->getStatus());
        self::assertSame($this->nord, $copy->getCurrentSite());
    }

    public function testExpiredHoldPassesToNextReserver(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition);
        $first = $this->reservations->reserve($this->member(), $edition);
        $second = $this->reservations->reserve($this->member(), $edition);

        $this->travel('+8 days');
        self::assertSame(1, $this->reservations->expireHolds());
        self::assertSame(ReservationStatus::EXPIREE, $first->getStatus());
        self::assertSame(ReservationStatus::PRETE, $second->getStatus());
        self::assertSame($copy, $second->getAssignedCopy());
    }

    public function testCancellingHeldReservationFreesCopy(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition);
        $reservation = $this->reservations->reserve($this->member(), $edition);

        $this->reservations->cancel($reservation);
        self::assertSame(ReservationStatus::ANNULEE, $reservation->getStatus());
        self::assertSame(CopyStatus::DISPONIBLE, $copy->getStatus());
    }

    public function testCannotReserveTwiceOrBeyondPlanLimit(): void
    {
        $m = $this->member();
        $e1 = $this->edition('A');
        $this->copy($e1);
        $this->reservations->reserve($m, $e1);

        try {
            $this->reservations->reserve($m, $e1);
            self::fail('double réservation acceptée');
        } catch (\DomainException $e) {
            self::assertStringContainsString('déjà une réservation', $e->getMessage());
        }

        $e2 = $this->edition('B');
        $this->copy($e2);
        $this->reservations->reserve($m, $e2);
        $e3 = $this->edition('C');
        $this->copy($e3);

        $this->expectExceptionMessage('Limite de 2 réservations');
        $this->reservations->reserve($m, $e3);
    }

    public function testRebalanceChangesHomeSite(): void
    {
        $copy = $this->copy($this->edition(), $this->nord);
        $transfer = $this->transfers->rebalance($copy, $this->sud);
        $this->transfers->receive($transfer);

        self::assertSame($this->sud, $copy->getHomeSite());
        self::assertSame($this->sud, $copy->getCurrentSite());
        self::assertSame(CopyStatus::DISPONIBLE, $copy->getStatus());
    }
}
