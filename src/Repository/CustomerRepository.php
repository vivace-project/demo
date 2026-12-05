<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Customer>
 */
final class CustomerRepository extends ServiceEntityRepository
{
    public const NUMBER_PREFIX = 'C-';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    /**
     * The number after the highest one given so far: "C-10151" after "C-10150". The numbers have the same length, so
     * the highest string is the highest number.
     */
    public function nextNumber(): string
    {
        $highest = $this->createQueryBuilder('c')
            ->select('MAX(c.number)')
            ->getQuery()
            ->getSingleScalarResult();

        $next = \is_string($highest) ? (int) substr($highest, \strlen(self::NUMBER_PREFIX)) + 1 : 10001;

        return self::NUMBER_PREFIX . $next;
    }
}
