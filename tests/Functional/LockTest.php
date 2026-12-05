<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The admin lock bundle on orders, customers, products and invoices: while anna has an edit page open, marco sees it
 * read-only, and the custom action "Mark as paid" and the batch action leave the record alone.
 */
final class LockTest extends DemoWebTestCase
{
    public function testASecondUserSeesTheOrderReadOnly(): void
    {
        $url = \sprintf('/admin/app/order/%d/edit', $this->order(10400)->getId());
        $this->logIn('anna');
        $page = $this->client->request('GET', $url);
        self::assertSame('own', $this->lockState($page));

        $this->logIn('marco');
        $page = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame('foreign', $this->lockState($page));
        self::assertStringContainsString('anna has been editing this item since', $this->alerts($page));
        self::assertSame('disabled', $page->filter('[name$="[reference]"]')->attr('disabled'));
    }

    /**
     * The edit page and the second user who may edit it.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function lockedAdmins(): iterable
    {
        yield 'customers' => ['/admin/app/customer/1/edit', 'sophie'];
        yield 'products' => ['/admin/app/product/1/edit', 'lukas'];
        yield 'invoices' => ['/admin/app/invoice/1/edit', 'petra'];
    }

    #[DataProvider('lockedAdmins')]
    public function testTheOtherAdminsAreLockedAsWell(string $url, string $secondUser): void
    {
        $this->logIn('anna');
        $this->client->request('GET', $url);

        $this->logIn($secondUser);
        $page = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame('foreign', $this->lockState($page));
    }

    public function testTheLockIsTheRecordsAlsoThroughTheChildAdmin(): void
    {
        $order = $this->order(10401);
        $this->logIn('anna');
        $this->client->request('GET', \sprintf('/admin/app/customer/%d/order/%d/edit', $order->getCustomer()?->getId(), $order->getId()));

        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $order->getId()));

        self::assertSame('foreign', $this->lockState($page));
    }

    public function testMarkAsPaidIsRefusedWhileSomeoneEditsTheInvoice(): void
    {
        $invoice = $this->openInvoice(5);
        $this->logIn('anna');
        $this->client->request('GET', \sprintf('/admin/app/invoice/%d/edit', $invoice->getId()));

        $this->logIn('petra');
        $this->client->request('GET', \sprintf('/admin/app/invoice/%d/mark-paid', $invoice->getId()));

        self::assertResponseRedirects(\sprintf('/admin/app/invoice/%d/show', $invoice->getId()));
        $page = $this->client->followRedirect();
        self::assertStringContainsString('anna has been editing this item since', $this->alerts($page));
        self::assertStringContainsString('so it cannot be changed right now', $this->alerts($page));
        $this->refresh();
        self::assertSame(InvoiceStatus::Open, $this->entityManager()->find(Invoice::class, $invoice->getId())?->getStatus());
    }

    public function testTheBatchActionSkipsTheOrdersSomeoneEdits(): void
    {
        $locked = $this->order(10402);
        $free   = $this->order(10403);
        foreach ([$locked, $free] as $order) {
            $order->setStatus(OrderStatus::Paid);
            $order->setShippedAt(null);
        }
        $this->entityManager()->flush();

        $this->logIn('anna');
        $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $locked->getId()));

        $this->logIn('marco');
        $list = $this->client->request('GET', '/admin/app/order/list');
        $form = $list->filter('form[action*="/admin/app/order/batch"]')->form();
        $this->client->request('POST', $form->getUri(), [
            'action'             => 'ship',
            'idx'                => [(string) $locked->getId(), (string) $free->getId()],
            'all_elements'       => false,
            '_vivace_csrf_token' => $form->get('_vivace_csrf_token')->getValue(),
        ]);
        $this->client->submit($this->client->getCrawler()->selectButton('Yes, execute')->form());
        $page = $this->client->followRedirect();

        self::assertStringContainsString('One item was skipped because it is being edited right now.', $this->alerts($page));
        self::assertStringContainsString('Orders marked as shipped: 1', $this->alerts($page));
        $this->refresh();
        self::assertSame(OrderStatus::Paid, $this->order(10402)->getStatus());
        self::assertSame(OrderStatus::Shipped, $this->order(10403)->getStatus());
    }

    public function testTheSecondPageLearnsWhenTheRecordIsFree(): void
    {
        $order = $this->order(10404);
        $url   = \sprintf('/admin/app/order/%d', $order->getId());
        $this->logIn('anna');
        $annasPage = $this->client->request('GET', $url . '/edit');

        $this->logIn('marco');
        $marcosPage = $this->client->request('GET', $url . '/edit');
        $this->lockRequest($url . '/lock/heartbeat', $marcosPage);
        self::assertResponseStatusCodeSame(409);
        self::assertFalse($this->json()['free']);

        // anna leaves the page: the theme's page script releases the lock
        $this->logIn('anna');
        $this->lockRequest($url . '/lock/release', $annasPage);

        $this->logIn('marco');
        $this->lockRequest($url . '/lock/heartbeat', $marcosPage);
        self::assertTrue($this->json()['free'], 'marco\'s page now opens the form');
        self::assertSame('own', $this->lockState($this->client->request('GET', $url . '/edit')));
    }

    public function testTheSameUserInASecondBrowserMayTakeTheRecordOver(): void
    {
        $url = \sprintf('/admin/app/order/%d/edit', $this->order(10405)->getId());
        $this->logIn('anna');
        $this->client->request('GET', $url);

        $this->logIn('anna', 'laptop');
        $page = $this->client->request('GET', $url);

        self::assertSame('foreign', $this->lockState($page));
        self::assertStringContainsString('You have been editing this item in another browser', $this->alerts($page));
        $this->client->click($page->selectLink('Edit it here instead (the other browser can then no longer save it)')->link());
        self::assertResponseRedirects($url);
        self::assertSame('own', $this->lockState($this->client->followRedirect()));
    }

    /**
     * A request of the lock's page script (heartbeat or release), with the token, the lock and the page of the page.
     */
    private function lockRequest(string $url, Crawler $page): void
    {
        $field = $page->filter('input[name$="[_vivace_admin_lock]"]');
        $this->client->request('POST', $url, [
            '_token' => (string) $field->attr('data-vivace-admin-lock-token-value'),
            'lock'   => (string) $field->attr('value'),
            'page'   => (string) $field->attr('data-vivace-admin-lock-page-value'),
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function lockState(Crawler $page): ?string
    {
        $field = $page->filter('input[name$="[_vivace_admin_lock]"]');
        self::assertCount(1, $field, 'the edit page carries the lock');

        return $field->attr('data-vivace-admin-lock-state-value');
    }
}
