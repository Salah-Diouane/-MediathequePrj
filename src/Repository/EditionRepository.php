<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Enum\CopyStatus;
use App\Enum\DocumentType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Edition>
 */
class EditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    /**
     * Recherche catalogue : titre (œuvre, édition, original), créateur, ISBN, éditeur.
     *
     * @return Paginator<Edition>
     */
    public function search(?string $q, ?DocumentType $type, ?int $siteId, bool $availableOnly, int $page = 1, int $perPage = 20): Paginator
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('w')
            ->join('e.work', 'w')
            ->orderBy('w.title', 'ASC')->addOrderBy('e.publicationYear', 'DESC');

        if ($q = trim((string) $q)) {
            $isbn = preg_replace('/[^0-9X]/i', '', $q);
            $sub = $this->getEntityManager()->createQueryBuilder()
                ->select('1')->from('App\Entity\Contribution', 'ct')->join('ct.contributor', 'p')
                ->where('(ct.work = w OR ct.edition = e)')->andWhere('p.name LIKE :q');
            $qb->andWhere($qb->expr()->orX(
                'w.title LIKE :q', 'w.originalTitle LIKE :q', 'e.title LIKE :q', 'e.publisher LIKE :q', 'w.genre LIKE :q',
                $qb->expr()->exists($sub->getDQL()),
                strlen($isbn) >= 10 ? 'e.isbn = :isbn' : '1 = 0',
            ))->setParameter('q', '%' . $q . '%');
            if (strlen($isbn) >= 10) {
                $qb->setParameter('isbn', $isbn);
            }
        }
        if ($type) {
            $qb->andWhere('w.type = :type')->setParameter('type', $type);
        }
        if ($siteId || $availableOnly) {
            $copyQb = $this->getEntityManager()->createQueryBuilder()
                ->select('1')->from('App\Entity\Copy', 'cp')->where('cp.edition = e')
                ->andWhere('cp.status NOT IN (:gone)');
            if ($siteId) {
                $copyQb->andWhere('cp.currentSite = :site');
                $qb->setParameter('site', $siteId);
            }
            if ($availableOnly) {
                $copyQb->andWhere('cp.status = :dispo');
                $qb->setParameter('dispo', CopyStatus::DISPONIBLE);
            }
            $qb->andWhere($qb->expr()->exists($copyQb->getDQL()))
                ->setParameter('gone', [CopyStatus::PERDU, CopyStatus::RETIRE]);
        }

        $qb->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage);

        return new Paginator($qb);
    }
}
