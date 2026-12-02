<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** Premier de la file d'attente (FIFO sur la date de réservation). */
    public function findNextWaiting(Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.edition = :e')->andWhere('r.status = :s')
            ->setParameter('e', $edition)->setParameter('s', ReservationStatus::EN_ATTENTE)
            ->orderBy('r.createdAt', 'ASC')->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function countWaiting(Edition $edition): int
    {
        return $this->count(['edition' => $edition, 'status' => ReservationStatus::EN_ATTENTE]);
    }

    public function countActiveForMember(Member $member): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.member = :m')->andWhere('r.status IN (:s)')
            ->setParameter('m', $member)->setParameter('s', ReservationStatus::active())
            ->getQuery()->getSingleScalarResult();
    }

    public function findActiveForMemberAndEdition(Member $member, Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.member = :m')->andWhere('r.edition = :e')->andWhere('r.status IN (:s)')
            ->setParameter('m', $member)->setParameter('e', $edition)->setParameter('s', ReservationStatus::active())
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function findReadyForCopy(Copy $copy): ?Reservation
    {
        return $this->findOneBy(['assignedCopy' => $copy, 'status' => ReservationStatus::PRETE]);
    }

    /** @return list<Reservation> */
    public function findActiveForMember(Member $member): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e', 'w')
            ->join('r.edition', 'e')->join('e.work', 'w')
            ->where('r.member = :m')->andWhere('r.status IN (:s)')
            ->setParameter('m', $member)->setParameter('s', ReservationStatus::active())
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** Rang dans la file (1 = prochain servi). */
    public function queuePosition(Reservation $reservation): int
    {
        if ($reservation->getStatus() !== ReservationStatus::EN_ATTENTE) {
            return 0;
        }

        return 1 + (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.edition = :e')->andWhere('r.status = :s')
            ->andWhere('r.createdAt < :c OR (r.createdAt = :c AND r.id < :id)')
            ->setParameter('e', $reservation->getEdition())
            ->setParameter('s', ReservationStatus::EN_ATTENTE)
            ->setParameter('c', $reservation->getCreatedAt())
            ->setParameter('id', $reservation->getId())
            ->getQuery()->getSingleScalarResult();
    }

    /** @return list<Reservation> */
    public function findExpiredHolds(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :s')->andWhere('r.holdUntil < :now')
            ->setParameter('s', ReservationStatus::PRETE)->setParameter('now', $now)
            ->getQuery()->getResult();
    }
}
