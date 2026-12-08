<?php

namespace App\Repository;

use App\Entity\Measurement;
use App\Entity\MeasurementCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Measurement>
 */
class MeasurementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Measurement::class);
    }

    /**
     * Pomiary danej kategorii posortowane po dacie, opcjonalnie zawężone do przedziału dat (włącznie z obiema granicami).
     *
     * @param 'ASC'|'DESC' $order
     *
     * @return Measurement[]
     */
    public function findForCategory(
        MeasurementCategory $category,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
        string $order = 'DESC',
    ): array {
        $order = $order === 'ASC' ? 'ASC' : 'DESC';

        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.category = :category')
            ->setParameter('category', $category)
            ->orderBy('m.measuredAt', $order)
            ->addOrderBy('m.id', $order);

        if ($from !== null) {
            $qb->andWhere('m.measuredAt >= :from')
                ->setParameter('from', $from->setTime(0, 0), Types::DATETIME_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('m.measuredAt < :to')
                ->setParameter('to', $to->setTime(0, 0)->modify('+1 day'), Types::DATETIME_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }
}
