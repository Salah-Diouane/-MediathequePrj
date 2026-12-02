<?php

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\PenaltyType;
use App\Service\Circulation\CirculationException;
use App\Tests\CirculationTestCase;

class LoanServiceTest extends CirculationTestCase
{
    public function testCheckoutUsesPlanDuration(): void
    {
        $loan = $this->loans->checkout($this->member(), $this->copy($this->edition()), $this->nord);

        self::assertSame('2026-03-16 23:59:59', $loan->getDueAt()->format('Y-m-d H:i:s'));
        self::assertSame(CopyStatus::EMPRUNTE, $loan->getCopy()->getStatus());
    }

    public function testSimultaneousLoansAreLimitedByPlan(): void
    {
        $m = $this->member();
        $this->loans->checkout($m, $this->copy($this->edition('A')), $this->nord);
        $this->loans->checkout($m, $this->copy($this->edition('B')), $this->nord);

        $this->expectException(CirculationException::class);
        $this->expectExceptionMessage('Limite de 2 prêts');
        $this->loans->checkout($m, $this->copy($this->edition('C')), $this->nord);
    }

    public function testCannotBorrowCopyLocatedOnOtherSite(): void
    {
        $this->expectExceptionMessage('localisé à Médiathèque Sud');
        $this->loans->checkout($this->member(), $this->copy($this->edition(), $this->sud), $this->nord);
    }

    public function testExpiredSubscriptionBlocksLoan(): void
    {
        $m = $this->member()->setSubscriptionEnd(new \DateTimeImmutable('2026-02-01'));

        $this->expectExceptionMessage('Abonnement expiré');
        $this->loans->checkout($m, $this->copy($this->edition()), $this->nord);
    }

    public function testOverdueLoanBlocksNewLoan(): void
    {
        $m = $this->member();
        $this->loans->checkout($m, $this->copy($this->edition('A')), $this->nord);
        $this->travel('+20 days');

        $this->expectExceptionMessage('en retard');
        $this->loans->checkout($m, $this->copy($this->edition('B')), $this->nord);
    }

    public function testLateReturnCreatesCappedPenalty(): void
    {
        $m = $this->member();
        $copy = $this->copy($this->edition());
        $this->loans->checkout($m, $copy, $this->nord);

        $this->travel('+18 days'); // échéance le 16, retour le 20 : 4 jours
        $result = $this->loans->checkin($copy, $this->nord);
        self::assertCount(1, $result->penalties);
        self::assertSame(PenaltyType::RETARD, $result->penalties[0]->getType());
        self::assertSame(80, $result->penalties[0]->getAmount());

        // Très gros retard : plafonné à 3 €
        $this->loans->checkout($m, $copy, $this->nord);
        $this->travel('+200 days');
        $m->setSubscriptionEnd(new \DateTimeImmutable('2027-12-31'));
        self::assertSame(300, $this->loans->checkin($copy, $this->nord)->penalties[0]->getAmount());
    }

    public function testOnTimeReturnHasNoPenalty(): void
    {
        $copy = $this->copy($this->edition());
        $this->loans->checkout($this->member(), $copy, $this->nord);
        $this->travel('+14 days');

        $result = $this->loans->checkin($copy, $this->nord);
        self::assertSame([], $result->penalties);
        self::assertSame(CopyStatus::DISPONIBLE, $copy->getStatus());
    }

    public function testDebtAboveThresholdBlocksLoan(): void
    {
        $m = $this->member();
        $copy = $this->copy($this->edition());
        $this->loans->checkout($m, $copy, $this->nord);
        $this->travel('+60 days');
        $this->loans->checkin($copy, $this->nord); // 3 € (plafond)
        $copy2 = $this->copy($this->edition('B'));
        $this->loans->checkout($m, $copy2, $this->nord);
        $this->travel('+60 days');
        $this->loans->checkin($copy2, $this->nord); // +3 € => 6 € >= 5 €

        $this->expectExceptionMessage('Pénalités impayées');
        $this->loans->checkout($m, $this->copy($this->edition('C')), $this->nord);
    }

    public function testRenewalExtendsDueDate(): void
    {
        $loan = $this->loans->checkout($this->member(), $this->copy($this->edition()), $this->nord);
        $this->loans->renew($loan);

        self::assertSame('2026-03-30', $loan->getDueAt()->format('Y-m-d'));
        self::assertSame(1, $loan->getRenewalCount());
    }

    public function testRenewalLimitedByPlan(): void
    {
        $loan = $this->loans->checkout($this->member(), $this->copy($this->edition()), $this->nord);
        $this->loans->renew($loan);

        $this->expectExceptionMessage('Nombre maximal de prolongations');
        $this->loans->renew($loan);
    }

    public function testRenewalRefusedWhenSomeoneIsWaiting(): void
    {
        $edition = $this->edition();
        $loan = $this->loans->checkout($this->member(), $this->copy($edition), $this->nord);
        $this->reservations->reserve($this->member(), $edition);

        $this->expectExceptionMessage('d\'autres adhérents attendent');
        $this->loans->renew($loan);
    }

    public function testRenewalRefusedWhenOverdue(): void
    {
        $loan = $this->loans->checkout($this->member(), $this->copy($this->edition()), $this->nord);
        $this->travel('+15 days');

        $this->expectExceptionMessage('en retard');
        $this->loans->renew($loan);
    }

    public function testLostCopyIsBilledAtReplacementCost(): void
    {
        $copy = $this->copy($this->edition());
        $loan = $this->loans->checkout($this->member(), $copy, $this->nord);

        $result = $this->loans->declareLost($loan);
        self::assertSame(CopyStatus::PERDU, $copy->getStatus());
        self::assertTrue($loan->isLost());
        self::assertSame(1890, $result->totalPenalties());
    }

    public function testDamagedReturnGoesToRepairThenServesQueue(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition);
        $this->loans->checkout($this->member(), $copy, $this->nord);
        $waiting = $this->reservations->reserve($this->member(), $edition);

        $result = $this->loans->checkin($copy, $this->nord, damageFee: 500);
        self::assertSame(CopyStatus::EN_REPARATION, $copy->getStatus());
        self::assertSame(PenaltyType::DEGRADATION, $result->penalties[0]->getType());
        self::assertNull($waiting->getAssignedCopy(), 'un exemplaire en réparation ne sert pas la file');

        $this->loans->markRepaired($copy);
        self::assertSame(CopyStatus::MIS_DE_COTE, $copy->getStatus());
        self::assertSame($copy, $waiting->getAssignedCopy());
    }

    public function testReturnOnOtherSiteSendsCopyHome(): void
    {
        $copy = $this->copy($this->edition(), $this->nord);
        $this->loans->checkout($this->member(), $copy, $this->nord);

        $result = $this->loans->checkin($copy, $this->sud);
        self::assertSame(CopyStatus::EN_TRANSIT, $copy->getStatus());
        self::assertStringContainsString('Médiathèque Nord', $result->outcome);
    }
}
