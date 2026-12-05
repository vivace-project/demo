<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Block;

use App\Feature\Features;
use App\Repository\OrderRepository;
use App\Service\SalesStatistics;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Twig\Environment;
use Vivace\AdminBundle\Admin\Pool;
use Vivace\BlockBundle\Block\BlockContextInterface;
use Vivace\BlockBundle\Block\Service\AbstractBlockService;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * The best-selling products, a beta block of the dashboard: it renders only for the users the feature flag
 * "dashboard_top_products" targets (config/packages/vivace_feature_flag.yaml), for everybody else nothing.
 */
#[AutoconfigureTag('vivace.block', ['context' => 'admin'])]
final class TopProductsBlockService extends AbstractBlockService
{
    public function __construct(
        Environment $twig,
        private readonly OrderRepository $orders,
        private readonly SalesStatistics $statistics,
        private readonly FeatureFlagManagerInterface $features,
        private readonly Pool $pool,
    ) {
        parent::__construct($twig);
    }

    public function configureSettings(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'days'     => 90,
            'limit'    => 5,
            'title'    => 'Top products, %days% days',
            'template' => 'block/top_products.html.twig',
        ]);
        $resolver->setAllowedTypes('days', 'int');
        $resolver->setAllowedTypes('limit', 'int');
    }

    public function execute(BlockContextInterface $blockContext, ?Response $response = null): Response
    {
        $response ??= new Response();
        if ($this->features->isDisabled(Features::DASHBOARD_TOP_PRODUCTS)) {
            return $response->setContent('');
        }

        $days  = $blockContext->getSetting('days');
        $limit = $blockContext->getSetting('limit');
        \assert(\is_int($days) && \is_int($limit));
        $products = $this->orders->topProducts($this->statistics->today()->modify(\sprintf('-%d days', $days)), $limit);

        return $this->renderResponse($blockContext->getTemplate(), [
            'block'         => $blockContext->getBlock(),
            'settings'      => $blockContext->getSettings(),
            'products'      => $products,
            'highest'       => max([1.0, ...array_column($products, 'revenue')]),
            'product_admin' => $this->pool->getAdminByAdminCode('admin.product'),
        ], $response);
    }
}
