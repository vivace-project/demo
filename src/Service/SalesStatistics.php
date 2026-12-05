<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Service;

use App\Enum\CustomerType;
use App\Repository\OrderRepository;
use Psr\Clock\ClockInterface;

/**
 * Figures of the dashboard blocks and the sales report, counted back from today.
 */
final readonly class SalesStatistics
{
    public function __construct(
        private OrderRepository $orders,
        private ClockInterface $clock,
    ) {
    }

    public function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * The number of orders in each of the last weeks, the current one last.
     *
     * @return list<array{label: string, start: \DateTimeImmutable, count: int}>
     */
    public function ordersPerWeek(int $weeks): array
    {
        $monday = $this->today()->modify('monday this week');
        $first  = $monday->modify(\sprintf('-%d weeks', $weeks - 1));

        $series = [];
        for ($week = $first; $week <= $monday; $week = $week->modify('+1 week')) {
            $series[$week->format('o-W')] = ['label' => 'W' . $week->format('W'), 'start' => $week, 'count' => 0];
        }
        foreach ($this->orders->salesSince($first) as $sale) {
            ++$series[$sale['orderDate']->format('o-W')]['count'];
        }

        return array_values($series);
    }

    /**
     * The revenue in CHF of each of the last months, by business and private customers, the current month last.
     *
     * @return list<array{month: \DateTimeImmutable, business: float, private: float, total: float, orders: int}>
     */
    public function revenuePerMonth(int $months): array
    {
        $current = $this->today()->modify('first day of this month');
        $first   = $current->modify(\sprintf('-%d months', $months - 1));

        $series = [];
        for ($month = $first; $month <= $current; $month = $month->modify('+1 month')) {
            $series[$month->format('Y-m')] = ['month' => $month, 'business' => 0.0, 'private' => 0.0, 'total' => 0.0, 'orders' => 0];
        }
        foreach ($this->orders->salesSince($first) as $sale) {
            $row = &$series[$sale['orderDate']->format('Y-m')];
            $row[CustomerType::Business === $sale['type'] ? 'business' : 'private'] += (float) $sale['total'];
            $row['total'] += (float) $sale['total'];
            ++$row['orders'];
            unset($row);
        }

        return array_values($series);
    }
}
