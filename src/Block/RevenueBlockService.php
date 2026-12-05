<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Block;

use App\Repository\OrderRepository;
use App\Service\SalesStatistics;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Twig\Environment;
use Vivace\AdminBundle\Admin\Pool;
use Vivace\BlockBundle\Block\BlockContextInterface;
use Vivace\BlockBundle\Block\Service\AbstractBlockService;

/**
 * The revenue of the last days as a stat box of the dashboard. Vivace's stats block counts the records of an admin;
 * a sum needs a block of its own, in the same look.
 */
#[AutoconfigureTag('vivace.block', ['context' => 'admin'])]
final class RevenueBlockService extends AbstractBlockService
{
    public function __construct(
        Environment $twig,
        private readonly OrderRepository $orders,
        private readonly SalesStatistics $statistics,
        private readonly Pool $pool,
    ) {
        parent::__construct($twig);
    }

    public function configureSettings(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'days'     => 30,
            'text'     => 'Revenue in CHF, %days% days',
            'icon'     => 'fas fa-money-bill-wave',
            'color'    => 'charcoal',
            'template' => 'block/revenue.html.twig',
        ]);
        $resolver->setAllowedTypes('days', 'int');
    }

    public function execute(BlockContextInterface $blockContext, ?Response $response = null): Response
    {
        $days = $blockContext->getSetting('days');
        \assert(\is_int($days));
        $admin = $this->pool->getAdminByAdminCode('admin.order');

        return $this->renderResponse($blockContext->getTemplate(), [
            'block'    => $blockContext->getBlock(),
            'settings' => $blockContext->getSettings(),
            'revenue'  => $this->orders->revenueSince($this->statistics->today()->modify(\sprintf('-%d days', $days))),
            // the orders behind the figure, through the filter "Ordered within" of the order list
            'url' => $admin->hasAccess('list') ? $admin->generateUrl('list', ['filter' => ['period' => ['value' => $days]]]) : null,
        ], $response);
    }
}
