<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ContactForm;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ContactForm>
 */
class ContactFormRepository extends ServiceEntityRepository
{
    public const FILTER_ALL = 'alle';
    /** Standalone contact forms from /kontakt ("ohne Kontext"). */
    public const FILTER_WITHOUT_CONTEXT = 'ohne-kontext';
    /** Contact forms that belong to a request ("mit Kontext"). */
    public const FILTER_WITH_CONTEXT = 'mit-kontext';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ContactForm::class);
    }

    public function findOneByNumber(string $number): ?ContactForm
    {
        $contactForm = $this->createQueryBuilder('c')
            ->addSelect('r')
            ->leftJoin('c.serviceRequest', 'r')
            ->andWhere('c.number = :number')
            ->setParameter('number', $number)
            ->getQuery()
            ->getOneOrNullResult();

        return $contactForm instanceof ContactForm ? $contactForm : null;
    }

    /**
     * Newest first (Changes §10). The request is fetch-joined, because an inverse
     * one-to-one side would otherwise be loaded with one query per row.
     *
     * @return list<ContactForm>
     */
    public function findByContextFilter(string $filter): array
    {
        $qb = $this->createQueryBuilder('c')
            ->addSelect('r')
            ->leftJoin('c.serviceRequest', 'r')
            ->orderBy('c.createdAt', \SortDirection::Descending);

        if (self::FILTER_WITHOUT_CONTEXT === $filter) {
            $qb->andWhere('r.id IS NULL');
        } elseif (self::FILTER_WITH_CONTEXT === $filter) {
            $qb->andWhere('r.id IS NOT NULL');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array{with: int, without: int}
     */
    public function countByContext(): array
    {
        $row = $this->createQueryBuilder('c')
            ->select('COUNT(c.id) AS total, COUNT(r.id) AS withContext')
            ->leftJoin('c.serviceRequest', 'r')
            ->getQuery()
            ->getSingleResult();

        if (!\is_array($row) || !is_numeric($row['total'] ?? null) || !is_numeric($row['withContext'] ?? null)) {
            throw new \UnexpectedValueException('Unexpected result of the contact form count query.');
        }

        return [
            'with' => (int) $row['withContext'],
            'without' => (int) $row['total'] - (int) $row['withContext'],
        ];
    }
}
