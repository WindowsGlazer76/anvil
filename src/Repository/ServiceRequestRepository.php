<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ServiceRequest;
use App\Enum\RequestStatus;
use App\Enum\StatusFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceRequest>
 */
class ServiceRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceRequest::class);
    }

    public function findOneByNumber(string $number): ?ServiceRequest
    {
        return $this->findOneBy(['number' => $number]);
    }

    /**
     * Newest first (Changes §10).
     *
     * @return list<ServiceRequest>
     */
    public function findByFilter(StatusFilter $filter): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.contactForm', 'c')
            ->orderBy('r.createdAt', \SortDirection::Descending);

        $statuses = match ($filter) {
            StatusFilter::All => null,
            StatusFilter::Open => [RequestStatus::Open],
            StatusFilter::Done => [RequestStatus::Converted],
            StatusFilter::Cancelled => [RequestStatus::Cancelled],
        };

        if (null !== $statuses) {
            $qb->andWhere('r.status IN (:statuses)')->setParameter('statuses', $statuses);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<string, int> status value => count
     */
    public function countByStatus(): array
    {
        return StatusCounts::fromRows($this->createQueryBuilder('r')
            ->select('r.status AS status, COUNT(r.id) AS total')
            ->groupBy('r.status')
            ->getQuery()
            ->getArrayResult());
    }
}
