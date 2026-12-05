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
 * The dashboard of the website's screenshot: the stat boxes, the chart "Orders per week", the latest orders and the
 * menu of the admins, with the nested group "Reports".
 */
final class DashboardTest extends DemoWebTestCase
{
    public function testTheBlocksOfTheDashboard(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');

        self::assertResponseIsSuccessful();
        $boxes = $page->filter('.small-box')->each(static fn (Crawler $box): string => trim($box->filter('.inner p')->text()));
        self::assertSame(['Open orders', 'Revenue in CHF, 30 days', 'New customers, 30 days', 'Overdue invoices'], $boxes);
        self::assertCount(1, $page->filter('svg.demo-chart'), 'the chart "Orders per week"');
        self::assertCount(12, $page->filter('svg.demo-chart .demo-chart-bar'), 'twelve weeks');
        self::assertCount(1, $page->filter('svg.demo-chart .demo-chart-bar-current'));
        self::assertStringContainsString('#10482', $page->filter('#Latest\ orders')->text());
        self::assertStringContainsString('Hofer Bau AG', $page->filter('#Latest\ orders')->text());
    }

    public function testTheStatBoxesLeadToTheirRecords(): void
    {
        $this->logIn('marco');
        $page       = $this->client->request('GET', '/admin/dashboard');
        $openOrders = (int) $page->filter('.small-box')->first()->filter('h3')->text();

        $list = $this->client->click($page->filter('.small-box')->first()->filter('a.small-box-footer')->link());

        self::assertResponseIsSuccessful();
        self::assertSame($openOrders, $list->filter('table.vivace-ba-list tbody tr')->count());
        self::assertStringNotContainsString('Shipped', $list->filter('table.vivace-ba-list tbody')->text());
    }

    public function testTheRevenueLeadsToTheOrdersOfThePeriod(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');
        $link = $page->filter('.small-box')->eq(1)->filter('a.small-box-footer')->link();

        $this->client->click($link);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('filter%5Bperiod%5D%5Bvalue%5D=30', $link->getUri());
    }

    public function testTheSidebarHasANestedGroupOfReports(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');

        $reports = $page->filter('li[data-adminlte4-group="sales/reports"]');
        self::assertCount(1, $reports, 'a group inside the group "Sales"');
        self::assertStringContainsString('Overdue invoices', $reports->text());
        self::assertCount(1, $page->filter('li[data-adminlte4-group="sales"] .nav-icon.fa-receipt'), 'the icon of the menu item "Orders"');
    }

    public function testTheHeaderAndTheSidebarOfTheTheme(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/dashboard');

        self::assertStringContainsString('sidebar-mini', (string) $page->filter('body')->attr('class'), 'the sidebar collapses to an icon bar');
        self::assertCount(1, $page->filter('[data-controller~="adminlte4-color-mode"]'), 'the color mode toggle');
        self::assertCount(1, $page->filter('[data-lte-toggle="fullscreen"]'), 'the fullscreen toggle');
        self::assertCount(2, $page->filter('a[href^="/locale/"]'), 'the language switch');
        self::assertSame('MB', $page->filter('.user-menu .demo-avatar')->text());
        self::assertSame('vivace', $page->filter('.brand-link .brand-text')->text());
        self::assertCount(1, $page->filter('form[action$="/admin/search"]'), 'the global search');
    }

    public function testACatalogUserSeesTheCatalogOnly(): void
    {
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/dashboard');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('.small-box'));
        self::assertStringContainsString('Products', $page->filter('.vivace-ba-content')->text());
    }
}
