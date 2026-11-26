<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OrderCompletion;
use App\Enum\CompletionStatus;
use App\Enum\StatusFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderCompletion>
 */
class OrderCompletionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderCompletion::class);
    }

    public function findOneByNumber(string $number): ?OrderCompletion
    {
        return $this->findOneBy(['number' => $number]);
    }

    /**
     * Completions have no "open" state, so StatusFilter::Open lists nothing.
     *
     * @return list<OrderCompletion>
     */
    public function findByFilter(StatusFilter $filter): array
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('o', 'r', 'c')
            ->join('a.serviceOrder', 'o')
            ->join('o.serviceRequest', 'r')
            ->join('r.contactForm', 'c')
            ->orderBy('a.createdAt', 'DESC');

        $statuses = match ($filter) {
            StatusFilter::All => null,
            StatusFilter::Open => [],
            StatusFilter::Done => [CompletionStatus::Completed],
            StatusFilter::Cancelled => [CompletionStatus::Cancelled],
        };

        if ([] === $statuses) {
            return [];
        }

        if (null !== $statuses) {
            $qb->andWhere('a.status IN (:statuses)')->setParameter('statuses', $statuses);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<string, int> status value => count
     */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('a.status AS status, COUNT(a.id) AS total')
            ->groupBy('a.status')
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
