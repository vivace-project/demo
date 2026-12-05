<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\CustomerType;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The queries of the dashboard and the sales report. They count every order that was not cancelled; grouping by
 * week or month happens in PHP (App\Service\SalesStatistics), as SQL has no portable function for it.
 *
 * @extends ServiceEntityRepository<Order>
 */
final class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    public function nextNumber(): int
    {
        $highest = $this->createQueryBuilder('o')
            ->select('MAX(o.number)')
            ->getQuery()
            ->getSingleScalarResult();

        return null === $highest ? 10001 : (int) $highest + 1;
    }

    /**
     * The revenue in CHF of the orders from the given day on.
     */
    public function revenueSince(\DateTimeImmutable $since): float
    {
        return (float) $this->createQueryBuilder('o')
            ->select('SUM(o.total)')
            ->where('o.orderDate >= :since')
            ->andWhere('o.status != :cancelled')
            ->setParameter('since', $since)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Date, total and customer type of each order from the given day on.
     *
     * @return list<array{orderDate: \DateTimeImmutable, total: string, type: CustomerType}>
     */
    public function salesSince(\DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('o')
            ->select('o.orderDate', 'o.total', 'c.type')
            ->join('o.customer', 'c')
            ->where('o.orderDate >= :since')
            ->andWhere('o.status != :cancelled')
            ->setParameter('since', $since)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * The customers with the highest revenue from the given day on.
     *
     * @return list<array{id: int, name: string, number: string, orders: int, revenue: float}>
     */
    public function topCustomers(\DateTimeImmutable $since, int $limit): array
    {
        $rows = $this->createQueryBuilder('o')
            ->select('c.id', 'c.number', 'c.type', 'c.companyName', 'c.firstName', 'c.lastName')
            ->addSelect('COUNT(o.id) AS orders', 'SUM(o.total) AS revenue')
            ->join('o.customer', 'c')
            ->where('o.orderDate >= :since')
            ->andWhere('o.status != :cancelled')
            ->groupBy('c.id')
            ->orderBy('revenue', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->setParameter('since', $since)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'id'   => (int) $row['id'],
            'name' => CustomerType::Business === $row['type']
                ? (string) $row['companyName']
                : trim($row['firstName'] . ' ' . $row['lastName']),
            'number'  => (string) $row['number'],
            'orders'  => (int) $row['orders'],
            'revenue' => (float) $row['revenue'],
        ], $rows);
    }

    /**
     * The products with the highest revenue from the given day on.
     *
     * @return list<array{id: int, sku: string, name: string, quantity: int, revenue: float}>
     */
    public function topProducts(\DateTimeImmutable $since, int $limit): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('p.id', 'p.sku', 'p.name')
            ->addSelect('SUM(i.quantity) AS quantity', 'SUM(i.quantity * i.unitPrice) AS revenue')
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->join('i.product', 'p')
            ->where('o.orderDate >= :since')
            ->andWhere('o.status != :cancelled')
            ->groupBy('p.id')
            ->orderBy('revenue', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->setParameter('since', $since)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'id'       => (int) $row['id'],
            'sku'      => (string) $row['sku'],
            'name'     => (string) $row['name'],
            'quantity' => (int) $row['quantity'],
            'revenue'  => (float) $row['revenue'],
        ], $rows);
    }

    /**
     * The revenue per section of the catalog ("Tools", "Construction site" ...) from the given day on.
     *
     * @return list<array{section: string, revenue: float}>
     */
    public function revenueBySection(\DateTimeImmutable $since): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(s.name, c.name) AS section', 'SUM(i.quantity * i.unitPrice) AS revenue')
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->join('i.product', 'p')
            ->join('p.category', 'c')
            ->leftJoin('c.parent', 's')
            ->where('o.orderDate >= :since')
            ->andWhere('o.status != :cancelled')
            ->groupBy('section')
            ->orderBy('revenue', \SortDirection::Descending)
            ->setParameter('since', $since)
            ->setParameter('cancelled', OrderStatus::Cancelled)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'section' => (string) $row['section'],
            'revenue' => (float) $row['revenue'],
        ], $rows);
    }
}
