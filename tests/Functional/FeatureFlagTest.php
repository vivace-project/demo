<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use Symfony\Component\DomCrawler\Crawler;

/**
 * The feature flags of the demo: the sales report (controller attribute, route default, menu entry) for the group
 * "pilot", the dashboard block "Top products" for the catalog role, both for everybody through APP_FEATURES, the beta
 * features in the user menu (feature_enabled() in Twig), and the invoices admin, which APP_FEATURES switches off as a
 * whole (#[FeatureEnabled] on the admin class).
 */
final class FeatureFlagTest extends DemoWebTestCase
{
    public function testAPilotSeesTheSalesReport(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/sales-report');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Sales report');
        self::assertStringContainsString('Top customers', $page->text());
        self::assertStringContainsString('Sales report', $this->sidebar($page), 'the menu entry');
        self::assertStringContainsString('Sales report', $page->filter('.user-menu')->text(), 'the beta features of the user menu');

        $this->client->request('GET', '/admin/sales-report.csv');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('Month,Orders,Business CHF,Private CHF,Total CHF', (string) $this->client->getResponse()->getContent());
    }

    public function testTheSalesReportIsOffForOthers(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');
        self::assertStringNotContainsString('Sales report', $this->sidebar($page));
        self::assertStringNotContainsString('Beta features', $page->filter('.user-menu')->text());

        $this->client->request('GET', '/admin/sales-report');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/sales-report.csv');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAppFeaturesSwitchesTheSalesReportOnForEverybody(): void
    {
        $this->setEnv('APP_FEATURES', '{"sales_report":true}');
        $this->logIn('marco');

        $page = $this->client->request('GET', '/admin/sales-report');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Sales report', $this->sidebar($page));
        $this->client->request('GET', '/admin/sales-report.csv');
        self::assertResponseIsSuccessful();
    }

    public function testAFeatureFlagIsNoAccessControl(): void
    {
        $this->setEnv('APP_FEATURES', '{"sales_report":true}');
        $this->logIn('lukas');

        // the catalog role may not see the orders, so neither their figures
        $this->client->request('GET', '/admin/sales-report');
        self::assertResponseStatusCodeSame(403);
    }

    public function testMakingAUserAPilotSwitchesTheReportOn(): void
    {
        $sophie = $this->user('sophie');
        $this->logIn('anna');
        $this->client->request('POST', '/admin/core/set-object-field-value', [
            '_vivace_admin' => 'admin.user',
            'context'       => 'list',
            'field'         => 'pilot',
            'objectId'      => (string) $sophie->getId(),
            'value'         => '1',
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();

        $this->logIn('sophie');
        $this->client->request('GET', '/admin/sales-report');
        self::assertResponseIsSuccessful();
    }

    public function testTheTopProductsAreForTheCatalogRole(): void
    {
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/dashboard');
        self::assertStringContainsString('Top products, 90 days', $page->text());

        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');
        self::assertStringNotContainsString('Top products', $page->text());
    }

    public function testAppFeaturesSwitchesTheTopProductsOnForEverybody(): void
    {
        $this->setEnv('APP_FEATURES', '{"dashboard_top_products":true}');
        $this->logIn('marco');

        $page = $this->client->request('GET', '/admin/dashboard');

        self::assertStringContainsString('Top products, 90 days', $page->text());
        self::assertStringContainsString('Top products on the dashboard', $page->filter('.user-menu')->text());
    }

    public function testInvoicingIsOnByDefault(): void
    {
        $this->logIn('anna');
        $order   = $this->order(10480);
        $invoice = $order->getInvoice();
        self::assertNotNull($invoice);

        $this->client->request('GET', '/admin/app/invoice/list');
        self::assertResponseIsSuccessful();

        $page = $this->client->request('GET', '/admin/dashboard');
        self::assertStringContainsString('Invoices', $this->sidebar($page));
        self::assertStringContainsString('Overdue invoices', $this->sidebar($page), 'the entry in Sales › Reports');
        self::assertContains('Overdue invoices', $this->statBoxes($page));

        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/show', $order->getId()));
        self::assertCount(2, $page->filter(\sprintf('a[href*="/admin/app/invoice/%d/show"]', $invoice->getId())), 'the tab "Invoice" and the field of the order');
    }

    public function testAppFeaturesSwitchesTheInvoicesAdminOff(): void
    {
        $this->setEnv('APP_FEATURES', '{"invoicing":false}');
        // the administrator, whose role grants everything else
        $this->logIn('anna');
        $order   = $this->order(10480);
        $invoice = $order->getInvoice();
        self::assertNotNull($invoice);

        foreach (['list', 'export?format=csv', $invoice->getId() . '/show', $invoice->getId() . '/mark-paid'] as $path) {
            $this->client->request('GET', '/admin/app/invoice/' . $path);
            self::assertResponseStatusCodeSame(404, $path);
        }

        $page = $this->client->request('GET', '/admin/dashboard');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Invoices', $this->sidebar($page));
        self::assertStringNotContainsString('Overdue invoices', $this->sidebar($page));
        self::assertSame(['Open orders', 'Revenue in CHF, 30 days', 'New customers, 30 days'], $this->statBoxes($page));
        self::assertStringNotContainsString('Invoices', $page->filter('.app-content')->text(), 'the list of the admins');

        // the pages of an order with an invoice still render, without the links to it
        foreach (['/admin/app/order/%d/show', '/admin/app/order/%d/edit'] as $path) {
            $page = $this->client->request('GET', \sprintf($path, $order->getId()));
            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter('a[href*="/admin/app/invoice/"]'), $path);
        }
    }

    /**
     * @return list<string>
     */
    private function statBoxes(Crawler $page): array
    {
        return $page->filter('.small-box')->each(static fn (Crawler $box): string => trim($box->filter('.inner p')->text()));
    }

    private function sidebar(Crawler $page): string
    {
        return $page->filter('.app-sidebar')->text();
    }
}
