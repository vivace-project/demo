<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Vivace's role security handler with the roles of config/packages/security.yaml: what each demo user may see and do.
 */
final class SecurityTest extends DemoWebTestCase
{
    /**
     * User, page, expected status.
     *
     * @return iterable<string, array{string, string, int}>
     */
    public static function access(): iterable
    {
        yield 'sales may not see the users' => ['marco', '/admin/app/user/list', 403];
        yield 'sales may edit orders' => ['marco', '/admin/app/order/create', 200];
        yield 'sales may see the products' => ['marco', '/admin/app/product/list', 200];
        yield 'sales may not change products' => ['marco', '/admin/app/product/1/edit', 403];
        yield 'accounting may see the orders' => ['petra', '/admin/app/order/list', 200];
        yield 'accounting may not change orders' => ['petra', '/admin/app/order/create', 403];
        yield 'accounting may edit invoices' => ['petra', '/admin/app/invoice/1/edit', 200];
        yield 'accounting may not see the products' => ['petra', '/admin/app/product/list', 403];
        yield 'catalog may edit products' => ['lukas', '/admin/app/product/1/edit', 200];
        yield 'catalog may edit categories' => ['lukas', '/admin/app/category/create', 200];
        yield 'catalog may not see the orders' => ['lukas', '/admin/app/order/list', 403];
        yield 'catalog may not see the customers' => ['lukas', '/admin/app/customer/list', 403];
        yield 'the administrator may see the users' => ['anna', '/admin/app/user/list', 200];
    }

    #[DataProvider('access')]
    public function testAccess(string $username, string $url, int $status): void
    {
        $this->logIn($username);
        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame($status);
    }

    /**
     * User, menu entries shown, menu entries hidden.
     *
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function menus(): iterable
    {
        yield 'administrator' => ['anna', ['Orders', 'Customers', 'Invoices', 'Products', 'Categories', 'Users'], []];
        yield 'sales' => ['marco', ['Orders', 'Customers', 'Invoices', 'Products', 'Categories', 'Overdue invoices'], ['Users']];
        yield 'accounting' => ['petra', ['Orders', 'Customers', 'Invoices'], ['Products', 'Users']];
        yield 'catalog' => ['lukas', ['Products', 'Categories'], ['Orders', 'Invoices', 'Users']];
    }

    /**
     * @param list<string> $shown
     * @param list<string> $hidden
     */
    #[DataProvider('menus')]
    public function testTheMenuShowsWhatTheRoleMaySee(string $username, array $shown, array $hidden): void
    {
        $this->logIn($username);
        $page = $this->client->request('GET', '/admin/dashboard');

        $menu = $page->filter('.app-sidebar .sidebar-menu')->text();
        foreach ($shown as $entry) {
            self::assertStringContainsString($entry, $menu);
        }
        foreach ($hidden as $entry) {
            self::assertStringNotContainsString($entry, $menu);
        }
    }

    public function testSalesSeeTheProductsWithoutTheirButtons(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/app/product/list');

        self::assertCount(0, $page->filter('a[href$="/admin/app/product/create"]'));
        self::assertCount(0, $page->filter('a[href$="/edit"]'));
        self::assertCount(0, $page->filter('[data-controller~="vivace-inline-edit"]'), 'no inline editing without the right to edit');
    }

    public function testVisitorsMustLogIn(): void
    {
        $this->client->request('GET', '/admin/app/order/list');

        self::assertResponseRedirects('/login');
    }
}
