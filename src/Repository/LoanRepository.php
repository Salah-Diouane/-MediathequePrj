<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function findActiveForCopy(Copy $copy): ?Loan
    {
        return $this->findOneBy(['copy' => $copy, 'returnedAt' => null]);
    }

    public function countActiveForMember(Member $member): int
    {
        return $this->count(['member' => $member, 'returnedAt' => null]);
    }

    /** @return list<Loan> */
    public function findActiveForMember(Member $member): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'w')
            ->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->where('l.member = :m')->andWhere('l.returnedAt IS NULL')
            ->setParameter('m', $member)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<Loan> */
    public function findHistoryForMember(Member $member, int $limit = 100): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'w')
            ->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->where('l.member = :m')->andWhere('l.returnedAt IS NOT NULL')
            ->setParameter('m', $member)
            ->orderBy('l.returnedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function hasOverdueForMember(Member $member, \DateTimeImmutable $now): bool
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.member = :m')->andWhere('l.returnedAt IS NULL')->andWhere('l.dueAt < :now')
            ->setParameter('m', $member)->setParameter('now', $now)
            ->getQuery()->getSingleScalarResult() > 0;
    }

    public function memberHasActiveLoanOfEdition(Member $member, int $editionId): bool
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->where('l.member = :m')->andWhere('l.returnedAt IS NULL')->andWhere('IDENTITY(c.edition) = :e')
            ->setParameter('m', $member)->setParameter('e', $editionId)
            ->getQuery()->getSingleScalarResult() > 0;
    }

    /** @return list<Loan> */
    public function findOverdue(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('m', 'c')
            ->join('l.member', 'm')->join('l.copy', 'c')
            ->where('l.returnedAt IS NULL')->andWhere('l.dueAt < :now')
            ->setParameter('now', $now)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()->getResult();
    }
}
