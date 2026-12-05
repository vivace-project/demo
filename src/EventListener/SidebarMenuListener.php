<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\EventListener;

use App\Feature\Features;
use Knp\Menu\ItemInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vivace\AdminBundle\Admin\Pool;
use Vivace\AdminBundle\Event\ConfigureMenuEvent;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * Adds the nested group "Reports" to the group "Sales" of the sidebar: Vivace's menu has two levels, groups and their
 * items, and the theme renders any depth a listener builds. The sales report is a beta feature, so its entry shows only
 * for the users its feature flag targets.
 */
final readonly class SidebarMenuListener
{
    public function __construct(
        private Pool $pool,
        private FeatureFlagManagerInterface $features,
    ) {
    }

    #[AsEventListener(event: ConfigureMenuEvent::SIDEBAR)]
    public function onConfigureSidebar(ConfigureMenuEvent $event): void
    {
        $sales = $event->getMenu()->getChild('sales');
        if (!$sales instanceof ItemInterface) {
            return;
        }

        $reports = $event->getFactory()->createItem('reports', [
            'label'  => 'Reports',
            'extras' => ['icon' => 'fas fa-chart-column', 'translation_domain' => 'messages'],
        ]);

        $invoices = $this->pool->getAdminByAdminCode('admin.invoice');
        if ($invoices->hasAccess('list')) {
            $reports->addChild('overdue_invoices', [
                'label'  => 'Overdue invoices',
                'uri'    => $invoices->generateUrl('list', ['filter' => ['overdue' => ['value' => 1]]]),
                'extras' => ['icon' => 'fas fa-hourglass-end', 'translation_domain' => 'messages'],
            ]);
        }

        // the report shows what the order list shows (App\Controller\SalesReportController)
        if ($this->features->isEnabled(Features::SALES_REPORT) && $this->pool->getAdminByAdminCode('admin.order')->hasAccess('list')) {
            $reports->addChild('sales_report', [
                'label'  => 'Sales report',
                'route'  => 'app_sales_report',
                'extras' => ['icon' => 'fas fa-chart-line', 'translation_domain' => 'messages'],
            ]);
        }

        if ($reports->hasChildren()) {
            $sales->addChild($reports);
        }
    }
}
