<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
final class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    /**
     * "INV-2026-01188" after "INV-2026-01187"; every year starts at 1.
     */
    public function nextNumber(\DateTimeImmutable $issuedAt): string
    {
        $prefix  = 'INV-' . $issuedAt->format('Y') . '-';
        $highest = $this->createQueryBuilder('i')
            ->select('MAX(i.number)')
            ->where('i.number LIKE :prefix')
            ->setParameter('prefix', $prefix . '%')
            ->getQuery()
            ->getSingleScalarResult();

        $next = \is_string($highest) ? (int) substr($highest, \strlen($prefix)) + 1 : 1;

        return \sprintf('%s%05d', $prefix, $next);
    }
}
