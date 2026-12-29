<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use PhpOffice\PhpSpreadsheet\Reader\Ods;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pages of every admin as the administrator sees them: list, a filtered list, show page, the forms to create and
 * to edit, and the export in each format.
 */
final class AdminPagesTest extends DemoWebTestCase
{
    /**
     * Admin path, entity class and the criteria of a record.
     *
     * @return iterable<string, array{string, class-string, array<string, mixed>}>
     */
    public static function admins(): iterable
    {
        yield 'orders' => ['/admin/app/order', Order::class, ['number' => 10482]];
        yield 'customers' => ['/admin/app/customer', Customer::class, ['companyName' => 'Hofer Bau AG']];
        yield 'invoices' => ['/admin/app/invoice', Invoice::class, ['status' => 'open']];
        yield 'products' => ['/admin/app/product', Product::class, ['sku' => 'SKU-0907']];
        yield 'categories' => ['/admin/app/category', Category::class, ['name' => 'Measuring']];
        yield 'users' => ['/admin/app/user', User::class, ['username' => 'marco']];
    }

    /**
     * Admin path, a filter and a text the filtered list shows.
     *
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function filters(): iterable
    {
        yield 'orders by status, under the column' => ['/admin/app/order', ['status' => ['value' => ['cancelled']]], 'Zürcher Velowerk GmbH'];
        yield 'orders by customer type, in the panel' => ['/admin/app/order', ['customer__type' => ['value' => 'business']], 'Hofer Bau AG'];
        yield 'customers by name' => ['/admin/app/customer', ['name' => ['value' => 'hofer']], 'Hofer Bau AG'];
        yield 'invoices that are overdue' => ['/admin/app/invoice', ['overdue' => ['value' => 1]], 'Overdue'];
        yield 'products by SKU' => ['/admin/app/product', ['sku' => ['value' => '0907']], 'Scaffolding set'];
        yield 'products low on stock' => ['/admin/app/product', ['lowStock' => ['value' => 1]], 'Rotary laser'];
        yield 'categories by name' => ['/admin/app/category', ['name' => ['value' => 'Measuring']], 'Measuring'];
        yield 'users in the pilot group' => ['/admin/app/user', ['pilot' => ['value' => 1]], 'Anna Meier'];
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    #[DataProvider('admins')]
    public function testList(string $path, string $class, array $criteria): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', $path . '/list');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $page->filter('table.vivace-ba-list tbody tr')->count());
    }

    /**
     * @param array<string, mixed> $filter
     */
    #[DataProvider('filters')]
    public function testFilteredList(string $path, array $filter, string $filtered): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', $path . '/list', ['filter' => $filter]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($filtered, $page->filter('table.vivace-ba-list tbody')->text());
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    #[DataProvider('admins')]
    public function testShowPage(string $path, string $class, array $criteria): void
    {
        $this->logIn('anna');
        $this->client->request('GET', \sprintf('%s/%d/show', $path, $this->id($class, $criteria)));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.vivace-ba-view');
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    #[DataProvider('admins')]
    public function testCreateForm(string $path, string $class, array $criteria): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', $path . '/create');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->selectButton('btn_create_and_edit'));
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    #[DataProvider('admins')]
    public function testEditForm(string $path, string $class, array $criteria): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', \sprintf('%s/%d/edit', $path, $this->id($class, $criteria)));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->selectButton('btn_update_and_edit'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function exports(): iterable
    {
        foreach (['order', 'customer', 'invoice', 'product'] as $admin) {
            yield $admin . ' as CSV' => ['/admin/app/' . $admin, 'csv', 'text/csv'];
            yield $admin . ' as XLSX' => ['/admin/app/' . $admin, 'xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
            yield $admin . ' as ODS' => ['/admin/app/' . $admin, 'ods', 'application/vnd.oasis.opendocument.spreadsheet'];
            yield $admin . ' as JSON' => ['/admin/app/' . $admin, 'json', 'application/json'];
        }
    }

    #[DataProvider('exports')]
    public function testExport(string $path, string $format, string $contentType): void
    {
        $this->logIn('anna');
        $this->client->request('GET', $path . '/export', ['format' => $format]);

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith($contentType, (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testTheExportOfAFilteredListHasItsRecordsOnly(): void
    {
        $this->logIn('anna');
        $this->client->request('GET', '/admin/app/order/export', ['format' => 'json', 'filter' => ['number' => ['value' => 10482]]]);

        $content = (string) $this->client->getInternalResponse()->getContent();
        $rows    = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        self::assertCount(1, $rows);
        self::assertSame('Hofer Bau AG', $rows[0]['Customer']);
        self::assertSame('shipped', $rows[0]['Status']);
    }

    public function testTheOdsExportIsASpreadsheetWithTheRecordsOfTheFilter(): void
    {
        $this->logIn('anna');
        $this->client->request('GET', '/admin/app/order/export', ['format' => 'ods', 'filter' => ['number' => ['value' => 10482]]]);

        // the reader needs a file; PhpSpreadsheet reads back what OpenSpout wrote
        $file = (string) tempnam(sys_get_temp_dir(), 'demo-export-');
        try {
            file_put_contents($file, (string) $this->client->getInternalResponse()->getContent());
            $spreadsheet = (new Ods())->load($file);
        }
        finally {
            unlink($file);
        }

        self::assertSame('OpenSpout', $spreadsheet->getProperties()->getCreator(), 'with both libraries, the engine "auto" writes ODS with OpenSpout');
        $rows = $spreadsheet->getActiveSheet()->toArray(null, false, false);
        self::assertCount(2, $rows, 'the header line and the order of the filter');
        self::assertSame(['Number', 'Customer', 'Customer number', 'Status'], \array_slice($rows[0], 0, 4));
        self::assertSame([10482, 'Hofer Bau AG', 'C-10061', 'shipped'], \array_slice($rows[1], 0, 4));
        self::assertIsFloat($rows[1][4], 'the order date is a date cell, not a text');
    }

    public function testTheBreadcrumbIsInTheHeaderBar(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/app/order/list');

        self::assertResponseIsSuccessful();
        $items = $page->filter('.app-header .adminlte4-header-breadcrumb .breadcrumb-item');
        self::assertGreaterThan(1, $items->count());
        self::assertSame('Order list', trim($items->last()->text()));
        self::assertCount(0, $page->filter('.app-content-header .breadcrumb'), 'not a second time next to the title');
    }

    public function testTheActionsOfAListRowAreIcons(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/app/order/list');

        self::assertResponseIsSuccessful();
        $actions = $page->filter('table.vivace-ba-list tbody tr')->first()->filter('a.btn');
        self::assertSame(['Show', 'Edit', 'Delivery note', 'Delete'], $actions->each(static fn (Crawler $link): string => (string) $link->attr('title')));
        $actions->each(static function (Crawler $link): void {
            // the label only for screen readers: the visible content is the icon
            $label = (string) $link->attr('title');
            self::assertCount(1, $link->filter('.visually-hidden'), $label . ': the label for screen readers only');
            self::assertSame($label, trim($link->filter('.visually-hidden')->text()));
            self::assertSame($label, trim($link->text()), 'no text besides the hidden label');
            self::assertCount(1, $link->filter('i'));
        });
    }

    public function testThePagesOfTheDemoHaveTheirBreadcrumbInTheHeaderBarToo(): void
    {
        // anna is in the group "pilot", for which the sales report is on
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/sales-report');

        self::assertResponseIsSuccessful();
        self::assertSame('Sales report', trim($page->filter('.app-header .adminlte4-header-breadcrumb .breadcrumb-item')->last()->text()));
        self::assertCount(0, $page->filter('.app-content-header .breadcrumb'));
    }

    public function testTheOrderListOfTheScreenshot(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/app/order/list');

        self::assertCount(25, $page->filter('table.vivace-ba-list tbody tr'), '25 per page');
        self::assertStringContainsString('1 / 52', $page->text(), '1,284 orders on 52 pages');
        // the newest first (other tests may have added orders after #10482)
        $numbers = $page->filter('table.vivace-ba-list tbody td.vivace-ba-list-field-integer')->each(static fn ($cell): int => (int) ltrim(trim($cell->text()), '#'));
        self::assertContains(10482, $numbers);
        self::assertSame(max($numbers), $numbers[0]);
        self::assertGreaterThan(0, $page->filter('a[href*="filter%5B_page%5D=2"]')->count(), 'a link to the second page');
        self::assertCount(1, $page->filter('[data-controller~="adminlte4-list-filter"]'), 'filters under the column headers');
        self::assertCount(1, $page->filter('[name="filter[status][value][]"]'), 'the status filter under its column');
        self::assertGreaterThan(0, $page->filter('[name="filter[customer__type][value]"]')->count(), 'the customer type in the panel');
    }

    public function testSortByAColumn(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/app/order/list', ['filter' => ['_sort_by' => 'total', '_sort_order' => 'DESC']]);

        $totals = $page->filter('table.vivace-ba-list tbody td.vivace-ba-list-field-currency')->each(
            static fn ($cell): float => (float) preg_replace('/[^\d.]/', '', $cell->text()),
        );
        $sorted = $totals;
        rsort($sorted);
        self::assertSame($sorted, $totals);
    }

    public function testTheGlobalSearchFindsCustomersAndOrders(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/search', ['q' => 'Hofer']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Hofer Bau AG', $page->text());
    }

    /**
     * The name filter of the customers is a callback filter, which the global search leaves out: it finds a person by
     * the last name through a searchable filter of its own. "Kälin" is in no e-mail address (sarah.kalin@...).
     */
    public function testTheGlobalSearchFindsACustomerByTheLastName(): void
    {
        $this->logIn('anna');
        $customer = $this->entityManager()->getRepository(Customer::class)->findOneBy(['number' => 'C-10001']);
        self::assertNotNull($customer);

        $page = $this->client->request('GET', '/admin/search', ['q' => 'Kälin']);

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $page->filter(\sprintf('a[href*="/admin/app/customer/%d/"]', $customer->getId()))->count());
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    private function id(string $class, array $criteria): int
    {
        $record = $this->entityManager()->getRepository($class)->findOneBy($criteria);
        self::assertNotNull($record);
        \assert(method_exists($record, 'getId'));

        return (int) $record->getId();
    }
}
