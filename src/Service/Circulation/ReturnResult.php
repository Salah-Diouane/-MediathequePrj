<?php

namespace App\Service\Circulation;

use App\Entity\Loan;
use App\Entity\Penalty;

final class ReturnResult
{
    /** @param list<Penalty> $penalties */
    public function __construct(
        public readonly Loan $loan,
        public readonly array $penalties,
        public readonly string $outcome,
    ) {
    }

    public function totalPenalties(): int
    {
        return array_sum(array_map(fn (Penalty $p) => $p->getAmount(), $this->penalties));
    }
}
