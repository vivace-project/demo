<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Controller;

use App\Chart\BarChart;
use App\Feature\Features;
use App\Repository\OrderRepository;
use App\Service\SalesStatistics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Vivace\AdminBundle\Admin\Pool;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * The sales report, a beta feature: a page of its own in the admin's layout. The page is gated by the controller
 * attribute FeatureEnabled, its CSV download by the route default _feature_enabled (config/routes.yaml); both answer
 * 404 while the feature is off for the user. Who may see the figures is the job of the security handler: the report
 * shows what the order list shows.
 */
final class SalesReportController extends AbstractController
{
    private const MONTHS = 12;

    public function __construct(
        private readonly SalesStatistics $statistics,
        private readonly OrderRepository $orders,
        private readonly Pool $pool,
    ) {
    }

    #[Route('/admin/sales-report', name: 'app_sales_report', methods: ['GET'])]
    #[FeatureEnabled(name: Features::SALES_REPORT)]
    public function report(Request $request): Response
    {
        $this->denyUnlessOrdersAreVisible();

        $months = $this->statistics->revenuePerMonth(self::MONTHS);
        $since  = $months[0]['month'];
        $bars   = [];
        foreach ($months as $index => $month) {
            $bars[] = [
                'label'   => (string) \IntlDateFormatter::formatObject($month['month'], 'MMM', $request->getLocale()),
                'values'  => [$month['business'], $month['private']],
                'title'   => (string) \IntlDateFormatter::formatObject($month['month'], 'MMMM y', $request->getLocale()),
                'current' => $index === array_key_last($months),
            ];
        }

        $revenue = array_sum(array_column($months, 'total'));
        $count   = array_sum(array_column($months, 'orders'));

        return $this->render('sales_report/index.html.twig', [
            'months'         => $months,
            'chart'          => BarChart::create($bars, ['Business', 'Private']),
            'revenue'        => $revenue,
            'orders'         => $count,
            'average'        => $count > 0 ? $revenue / $count : 0.0,
            'customers'      => $this->orders->topCustomers($since, 10),
            'sections'       => $this->orders->revenueBySection($since),
            'customer_admin' => $this->pool->getAdminByAdminCode('admin.customer'),
        ]);
    }

    /**
     * The revenue per month as CSV; routed in config/routes.yaml with the route default _feature_enabled.
     */
    public function csv(): Response
    {
        $this->denyUnlessOrdersAreVisible();

        $lines = [['Month', 'Orders', 'Business CHF', 'Private CHF', 'Total CHF']];
        foreach ($this->statistics->revenuePerMonth(self::MONTHS) as $month) {
            $lines[] = [
                $month['month']->format('Y-m'),
                (string) $month['orders'],
                number_format($month['business'], 2, '.', ''),
                number_format($month['private'], 2, '.', ''),
                number_format($month['total'], 2, '.', ''),
            ];
        }

        $csv = implode('', array_map(static fn (array $line): string => implode(',', $line) . "\r\n", $lines));

        return new Response($csv, Response::HTTP_OK, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'sales-report.csv'),
        ]);
    }

    private function denyUnlessOrdersAreVisible(): void
    {
        if (!$this->pool->getAdminByAdminCode('admin.order')->hasAccess('list')) {
            throw $this->createAccessDeniedException();
        }
    }
}
