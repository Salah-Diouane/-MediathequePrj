<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** Exemplaire disponible en rayon, en privilégiant le site demandé. */
    public function findFirstAvailable(Edition $edition, ?Site $onlyAt = null, ?Site $excluding = null): ?Copy
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.edition = :e')->andWhere('c.status = :s')
            ->setParameter('e', $edition)->setParameter('s', CopyStatus::DISPONIBLE)
            ->orderBy('c.id', 'ASC')->setMaxResults(1);
        if ($onlyAt) {
            $qb->andWhere('c.currentSite = :site')->setParameter('site', $onlyAt);
        }
        if ($excluding) {
            $qb->andWhere('c.currentSite != :ex')->setParameter('ex', $excluding);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function countInCollection(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.edition = :e')->andWhere('c.status NOT IN (:out)')
            ->setParameter('e', $edition)->setParameter('out', [CopyStatus::PERDU, CopyStatus::RETIRE])
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Disponibilités par site pour une édition : [siteId => ['site' => Site, 'total' => n, 'available' => n]].
     *
     * @return array<int, array{site: Site, total: int, available: int}>
     */
    public function availabilityBySite(Edition $edition): array
    {
        $out = [];
        foreach ($edition->getCopies() as $copy) {
            if (!$copy->getStatus()->isInCollection()) {
                continue;
            }
            $site = $copy->getHomeSite();
            $out[$site->getId()] ??= ['site' => $site, 'total' => 0, 'available' => 0];
            ++$out[$site->getId()]['total'];
            if ($copy->getStatus() === CopyStatus::DISPONIBLE) {
                $cur = $copy->getCurrentSite();
                $out[$cur->getId()] ??= ['site' => $cur, 'total' => 0, 'available' => 0];
                ++$out[$cur->getId()]['available'];
            }
        }

        return $out;
    }
}
