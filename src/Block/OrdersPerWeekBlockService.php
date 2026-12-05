<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Block;

use App\Chart\BarChart;
use App\Service\SalesStatistics;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Twig\Environment;
use Vivace\BlockBundle\Block\BlockContextInterface;
use Vivace\BlockBundle\Block\Service\AbstractBlockService;

/**
 * The chart "Orders per week" of the dashboard: the orders of the last weeks, the current week highlighted.
 */
#[AutoconfigureTag('vivace.block', ['context' => 'admin'])]
final class OrdersPerWeekBlockService extends AbstractBlockService
{
    public function __construct(
        Environment $twig,
        private readonly SalesStatistics $statistics,
    ) {
        parent::__construct($twig);
    }

    public function configureSettings(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'weeks'    => 12,
            'title'    => 'Orders per week',
            'template' => 'block/orders_per_week.html.twig',
        ]);
        $resolver->setAllowedTypes('weeks', 'int');
    }

    public function execute(BlockContextInterface $blockContext, ?Response $response = null): Response
    {
        $weeks = $blockContext->getSetting('weeks');
        \assert(\is_int($weeks));
        $series = $this->statistics->ordersPerWeek($weeks);
        $last   = \array_key_last($series);

        $bars = [];
        foreach ($series as $index => $week) {
            $bars[] = [
                'label'   => $week['label'],
                'values'  => [(float) $week['count']],
                'title'   => \sprintf('%s: %d', $week['label'], $week['count']),
                'current' => $index === $last,
            ];
        }

        return $this->renderResponse($blockContext->getTemplate(), [
            'block'    => $blockContext->getBlock(),
            'settings' => $blockContext->getSettings(),
            'chart'    => BarChart::create($bars),
            'total'    => array_sum(array_column($series, 'count')),
        ], $response);
    }
}
