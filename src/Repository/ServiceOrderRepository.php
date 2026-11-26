<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ServiceOrder;
use App\Enum\OrderStatus;
use App\Enum\StatusFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceOrder>
 */
class ServiceOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceOrder::class);
    }

    public function findOneByNumber(string $number): ?ServiceOrder
    {
        return $this->findOneBy(['number' => $number]);
    }

    /**
     * Newest first (Changes §10).
     *
     * @return list<ServiceOrder>
     */
    public function findByFilter(StatusFilter $filter): array
    {
        $qb = $this->createQueryBuilder('o')
            ->addSelect('r', 'c')
            ->join('o.serviceRequest', 'r')
            ->join('r.contactForm', 'c')
            ->orderBy('o.createdAt', 'DESC');

        $statuses = match ($filter) {
            StatusFilter::All => null,
            StatusFilter::Open => [OrderStatus::Open],
            StatusFilter::Done => [OrderStatus::Completed],
            StatusFilter::Cancelled => [OrderStatus::Cancelled],
        };

        if (null !== $statuses) {
            $qb->andWhere('o.status IN (:statuses)')->setParameter('statuses', $statuses);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<string, int> status value => count
     */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('o')
            ->select('o.status AS status, COUNT(o.id) AS total')
            ->groupBy('o.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $status = $row['status'] instanceof \BackedEnum ? $row['status']->value : (string) $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }
}
