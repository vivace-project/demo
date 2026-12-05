<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use Vivace\AuditBundle\Entity\AuditEntry;

/**
 * The audit trail of orders, customers and products: the history of a record and the audit log of the administrator.
 */
final class AuditTest extends DemoWebTestCase
{
    public function testAChangeOfAnOrderShowsInItsHistory(): void
    {
        $order  = $this->order(10310);
        $before = $order->getInternalNote();
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $order->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[internalNote]')]->setValue('Call before delivery.');
        $this->client->submit($form);
        self::assertResponseRedirects();

        $history = $this->client->request('GET', \sprintf('/admin/app/order/%d/history', $order->getId()));

        self::assertResponseIsSuccessful();
        $rows = $history->filter('#revisions tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('marco', $rows->eq(0)->text());
        self::assertStringContainsString('app:demo:reset', $rows->eq(1)->text());

        [$update, $create] = $this->revisions($order);
        // only the note: the times of the demo data are whole minutes like those of the form, and the total keeps its
        // number (ignore_decimal_notation)
        $entry = $this->entityManager()->find(AuditEntry::class, $update);
        self::assertInstanceOf(AuditEntry::class, $entry);
        $changed = array_keys(array_filter($entry->getDataNew(), static fn (mixed $value, string $field): bool => $value !== ($entry->getDataOld()[$field] ?? null), \ARRAY_FILTER_USE_BOTH));
        self::assertSame(['internalNote'], $changed);

        $compare = $this->client->request('GET', \sprintf('/admin/app/order/%d/history/%d/%d/compare', $order->getId(), $create, $update));
        self::assertResponseIsSuccessful();
        $note = $compare->filterXPath('//th[normalize-space()="Internal note"]/following-sibling::td');
        self::assertSame([(string) $before, 'Call before delivery.'], $note->each(static fn ($cell): string => trim($cell->text())));
    }

    public function testARevisionShowsTheOrderAsItWasThen(): void
    {
        $order  = $this->order(10311);
        $before = (string) $order->getReference();
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $order->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[reference]')]->setValue('PO-CHANGED');
        $this->client->submit($form);

        [, $create] = $this->revisions($order);
        $revision   = $this->client->request('GET', \sprintf('/admin/app/order/%d/history/%d/view', $order->getId(), $create));

        self::assertResponseIsSuccessful();
        self::assertSame($before, trim($revision->filterXPath('//th[normalize-space()="Reference"]/following-sibling::td[1]')->text()));
        // relations come along: the customer of the order
        self::assertStringContainsString((string) $this->order(10311)->getCustomer(), $revision->filter('.app-main')->text());
    }

    /**
     * SQLite returns the price 99.00 as "99", the form sends "99.00" back: with ignore_decimal_notation that is no
     * change (config/packages/vivace_audit.yaml).
     */
    public function testSavingAProductUnchangedRecordsNothing(): void
    {
        $product = $this->product('SKU-7718');
        $this->logIn('lukas');
        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $product->getId()));
        $this->client->submit($page->selectButton('btn_update_and_edit')->form());
        self::assertResponseRedirects();

        $updates = $this->entityManager()->createQuery('SELECT COUNT(e.id) FROM ' . AuditEntry::class . ' e WHERE e.object = :object AND e.action = :action')
            ->setParameters(['object' => Product::class . ': ' . $product->getId(), 'action' => 'update'])
            ->getSingleScalarResult();
        self::assertSame(0, (int) $updates);
    }

    public function testOnlyTheAdministratorSeesTheAuditLog(): void
    {
        $this->logIn('anna');
        $dashboard = $this->client->request('GET', '/admin/dashboard');
        self::assertStringContainsString('Audit log', $dashboard->filter('.app-sidebar, .main-sidebar, aside')->text());

        $log = $this->client->request('GET', '/admin/audit-log/list');
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $log->filter('table tbody tr')->count());

        $entry = $this->entityManager()->createQuery('SELECT e FROM ' . AuditEntry::class . ' e ORDER BY e.id ASC')->setMaxResults(1)->getSingleResult();
        self::assertInstanceOf(AuditEntry::class, $entry);
        $this->client->request('GET', \sprintf('/admin/audit-log/%d/show', $entry->getId()));
        self::assertResponseIsSuccessful();

        $this->logIn('marco');
        $dashboard = $this->client->request('GET', '/admin/dashboard');
        self::assertStringNotContainsString('Audit log', $dashboard->text());
        $this->client->request('GET', '/admin/audit-log/list');
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheAuditLogKeepsADeletedProduct(): void
    {
        $product = new Product();
        $product->setSku('SKU-9101');
        $product->setName('Ear plugs');
        $product->setCategory($this->product('SKU-3310')->getCategory());
        $product->setPrice('4.50');
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();
        $id = $product->getId();

        $this->logIn('lukas');
        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/delete', $id));
        $this->client->submit($page->selectButton('btn_delete')->form());
        self::assertResponseRedirects();
        $this->refresh();
        self::assertNull($this->entityManager()->find(Product::class, $id));

        $this->logIn('anna');
        $log = $this->client->request('GET', '/admin/audit-log/list', ['filter' => ['object' => ['value' => Product::class . ': ' . $id]]]);

        self::assertResponseIsSuccessful();
        $rows = $log->filter('table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('delete', $rows->eq(0)->text());
        self::assertStringContainsString('lukas', $rows->eq(0)->text());
        self::assertStringContainsString('create', $rows->eq(1)->text());
    }

    public function testAccountingSeesOrdersButNotTheirHistory(): void
    {
        $order = $this->order(10312);
        $this->logIn('petra');

        $this->client->request('GET', \sprintf('/admin/app/order/%d/show', $order->getId()));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', \sprintf('/admin/app/order/%d/history', $order->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return list<int> the ids of the entries of an order, newest first
     */
    private function revisions(Order $order): array
    {
        $ids = $this->entityManager()->createQuery('SELECT e.id FROM ' . AuditEntry::class . ' e WHERE e.object = :object ORDER BY e.id DESC')
            ->setParameter('object', Order::class . ': ' . $order->getId())
            ->getSingleColumnResult();

        return array_map(static fn (mixed $id): int => (int) $id, $ids);
    }
}
