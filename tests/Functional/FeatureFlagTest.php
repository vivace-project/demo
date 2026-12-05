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
 * "pilot", the dashboard block "Top products" for the catalog role, both for everybody through APP_FEATURES, and the
 * beta features in the user menu (feature_enabled() in Twig).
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

    private function sidebar(Crawler $page): string
    {
        return $page->filter('.app-sidebar')->text();
    }
}
