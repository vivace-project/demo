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
use App\Entity\Order;
use App\Enum\InvoiceStatus;
use App\Enum\OrderStatus;

/**
 * The invoice admin: the custom action "Mark as paid" (a question, then the change), its batch action, the order
 * chosen in the modal of the list widget, and who may do what.
 */
final class InvoiceAdminTest extends DemoWebTestCase
{
    public function testMarkAnInvoiceAsPaid(): void
    {
        $invoice = $this->openInvoice(0);
        $this->logIn('petra');
        $page = $this->client->request('GET', \sprintf('/admin/app/invoice/%d/show', $invoice->getId()));
        $link = $page->filter('a[href$="/mark-paid"]');
        self::assertGreaterThan(0, $link->count(), 'the button of the custom action');

        $question = $this->client->click($link->first()->link());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(\sprintf('Has invoice %s', $invoice->getNumber()), $question->text());
        $this->client->submit($question->selectButton('Yes, mark as paid')->form());

        self::assertResponseRedirects(\sprintf('/admin/app/invoice/%d/show', $invoice->getId()));
        $page = $this->client->followRedirect();
        self::assertStringContainsString(\sprintf('Invoice %s is marked as paid.', $invoice->getNumber()), $this->alerts($page));
        $this->refresh();
        $paid = $this->entityManager()->find(Invoice::class, $invoice->getId());
        self::assertInstanceOf(Invoice::class, $paid);
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
        self::assertSame(date('Y-m-d'), $paid->getPaidAt()?->format('Y-m-d'));
    }

    public function testTheActionNeedsTheTokenOfItsForm(): void
    {
        $invoice = $this->openInvoice(1);
        $this->logIn('petra');
        $this->client->request('POST', \sprintf('/admin/app/invoice/%d/mark-paid', $invoice->getId()), ['_vivace_csrf_token' => 'forged']);

        self::assertResponseStatusCodeSame(400);
    }

    public function testTheBatchActionMarksTheSelectedInvoicesAsPaid(): void
    {
        $first  = $this->openInvoice(2);
        $second = $this->openInvoice(3);
        $this->logIn('petra');
        $list = $this->client->request('GET', '/admin/app/invoice/list');
        $form = $list->filter('form[action*="/admin/app/invoice/batch"]')->form();
        $this->client->request('POST', $form->getUri(), [
            'action'             => 'mark_paid',
            'idx'                => [(string) $first->getId(), (string) $second->getId()],
            'all_elements'       => false,
            '_vivace_csrf_token' => $form->get('_vivace_csrf_token')->getValue(),
        ]);
        $this->client->submit($this->client->getCrawler()->selectButton('Yes, execute')->form());

        self::assertResponseRedirects();
        $page = $this->client->followRedirect();
        self::assertStringContainsString('Invoices marked as paid: 2', $this->alerts($page));
        $this->refresh();
        foreach ([$first->getId(), $second->getId()] as $id) {
            self::assertSame(InvoiceStatus::Paid, $this->entityManager()->find(Invoice::class, $id)?->getStatus());
        }
    }

    public function testSalesMaySeeButNotMarkInvoices(): void
    {
        $invoice = $this->openInvoice(4);
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/invoice/%d/show', $invoice->getId()));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('a[href$="/mark-paid"]'));

        $this->client->request('GET', \sprintf('/admin/app/invoice/%d/mark-paid', $invoice->getId()));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', \sprintf('/admin/app/invoice/%d/edit', $invoice->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreateAnInvoiceForAnOrderChosenInTheModal(): void
    {
        // a pending order has no invoice yet
        $order = $this->entityManager()->getRepository(Order::class)->findOneBy(['status' => OrderStatus::Pending]);
        self::assertInstanceOf(Order::class, $order);
        self::assertNull($order->getInvoice());
        $this->logIn('petra');
        $page = $this->client->request('GET', '/admin/app/invoice/create');
        self::assertCount(1, $page->filter('[data-vivace-association-mode-value="list"]'), 'the order in the list widget, which opens a modal');

        // the modal shows the order list of the order admin
        $this->client->request('GET', '/admin/app/order/list', ['_xml_http_request' => 1], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();

        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[order]')]->setValue((string) $order->getId());
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        $invoice = $this->entityManager()->getRepository(Invoice::class)->findOneBy(['order' => $order->getId()]);
        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertMatchesRegularExpression('/^INV-\d{4}-\d{5}$/', $invoice->getNumber());
        self::assertSame($order->getTotal(), $invoice->getAmount(), 'the total of the order');
    }
}
