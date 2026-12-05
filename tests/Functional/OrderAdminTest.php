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
use App\Enum\OrderStatus;
use App\Enum\ShippingMethod;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The order admin: the form with its tabs and columns, the inline table of the items and the embedded delivery
 * address, the show page, inline editing of the status, the batch action "Mark as shipped", the delivery note and the
 * orders of a customer (the child admin).
 */
final class OrderAdminTest extends DemoWebTestCase
{
    public function testTheFormHasTheTabsGroupsAndFieldsOfTheScreenshot(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $this->order(10482)->getId()));

        self::assertResponseIsSuccessful();
        self::assertSame(['General', 'Delivery address'], $page->filter('.nav-tabs [data-bs-toggle="tab"]')->each(static fn (Crawler $tab): string => trim($tab->text())));
        $general = $page->filter('.tab-pane')->eq(0);

        // the order and its items in the wide column, the delivery beside them in the narrow one
        self::assertSame(['Order', 'Items', 'Delivery'], $this->groupTitles($general));
        self::assertSame(['col-lg-8', 'col-lg-8', 'col-lg-4 demo-aside'], $general->filter('.row')->first()->children()->each(static fn (Crawler $column): string => (string) $column->attr('class')));

        $order = $this->group($general, 'Order');
        foreach (['[customer]', '[status]', '[orderDate]', '[reference]'] as $field) {
            self::assertCount(1, $order->filter(\sprintf('[name$="%s"]', $field)), $field);
        }
        $rows = $order->filter('.card-body > .row > [id^="vivace-ba-field-container-"]');
        self::assertSame(array_fill(0, 4, true), $rows->each(static fn (Crawler $row): bool => \in_array('col-md-6', explode(' ', (string) $row->attr('class')), true)), 'two fields side by side');

        self::assertStringContainsString('SKU-0907 Scaffolding set', $this->group($general, 'Items')->filter('table')->text(), 'the items as an inline table');

        $delivery = $this->group($general, 'Delivery');
        foreach (['[shippingMethod]', '[shippedAt]', '[trackingNumber]', '[internalNote]'] as $field) {
            self::assertCount(1, $delivery->filter(\sprintf('[name$="%s"]', $field)), $field);
        }

        $form = $page->selectButton('btn_update_and_edit')->form();
        self::assertSame('PO-' . date('Y') . '-1187', $form[$this->fieldName($form, '[reference]')]->getValue());
        self::assertSame('express', $form[$this->fieldName($form, '[shippingMethod]')]->getValue());
        self::assertSame('99.00.481036.20579', $form[$this->fieldName($form, '[trackingNumber]')]->getValue());

        $address = $page->filter('.tab-pane')->eq(1);
        self::assertSame(['Delivery address'], $this->groupTitles($address));
        self::assertCount(1, $address->filter('[name$="[deliveryAddress][street]"]'), 'the delivery address as an embedded form');
    }

    public function testTheDatesOfTheFormHaveNoSeconds(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $this->order(10482)->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();

        // "Dec 5, 2026, 9:14 AM": date and time of the user's language, with hours and minutes only
        $pattern = '/^[A-Z][a-z]{2} \d{1,2}, \d{4}, \d{1,2}:\d{2}[\s\x{202F}\x{00A0}][AP]M$/u';
        self::assertMatchesRegularExpression($pattern, (string) $form[$this->fieldName($form, '[orderDate]')]->getValue());
        self::assertMatchesRegularExpression($pattern, (string) $form[$this->fieldName($form, '[shippedAt]')]->getValue());
    }

    /**
     * The form edits whole minutes: an order time with seconds, from the demo data or the batch action "Mark as
     * shipped", would change on the next save, and the history would show it as a change of the order.
     */
    public function testTheOrderTimesAreWholeMinutes(): void
    {
        $times = $this->entityManager()->createQuery('SELECT o.orderDate, o.shippedAt FROM ' . Order::class . ' o')->getArrayResult();

        $withSeconds = array_filter(array_merge(...array_map('array_values', $times)), static fn (mixed $time): bool => $time instanceof \DateTimeInterface && '00' !== $time->format('s'));
        self::assertSame([], $withSeconds);
        self::assertCount(1284, $times);
    }

    public function testTheOrdersOfTheScreenshotsAreShippedAtAFixedTime(): void
    {
        foreach ([10482, 10478] as $number) {
            $order = $this->order($number);
            self::assertEquals($order->getOrderDate()->modify('+76 minutes'), $order->getShippedAt(), '#' . $number);
        }
    }

    public function testAShippedOrderNeedsTheShippingDateBesideTheStatus(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $this->order(10482)->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[shippedAt]')]->setValue('');

        $page = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('A shipped order needs the date of the shipment.', $this->group($page->filter('.tab-pane')->eq(0), 'Delivery')->text());
        $this->refresh();
        self::assertNotNull($this->order(10482)->getShippedAt(), 'nothing saved');
    }

    public function testTheShowPageHasTheGroupsOfTheForm(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/show', $this->order(10482)->getId()));

        self::assertResponseIsSuccessful();
        self::assertSame(['Order', 'Delivery', 'Items'], $this->groupTitles($page));
        self::assertStringContainsString('INV-', $this->group($page, 'Order')->text(), 'the invoice');
        $delivery = $this->group($page, 'Delivery')->text();
        self::assertStringContainsString('99.00.481036.20579', $delivery);
        self::assertStringContainsString('Bernstrasse 101', $delivery, 'the delivery address');
        self::assertStringContainsString('Deliver to site entrance B', $delivery, 'the internal note');
        self::assertMatchesRegularExpression('/CHF[\s\x{a0}]4,820\.00/u', $this->group($page, 'Items')->filter('tfoot')->text(), 'the total');
    }

    public function testCreateAnOrderWithItems(): void
    {
        $this->logIn('marco');
        $page   = $this->client->request('GET', '/admin/app/order/create');
        $form   = $page->selectButton('btn_create_and_edit')->form();
        $values = $form->getPhpValues();
        $root   = array_key_first(array_filter($values, 'is_array'));
        \assert(\is_string($root));

        $values[$root]['customer']  = (string) $this->customer('Keller Druck AG')->getId();
        $values[$root]['reference'] = 'PO-TEST-1';
        // a row added with "Add new": the product with its list price, and one with a price of its own
        $values[$root]['items'] = [
            ['product' => (string) $this->product('SKU-3310')->getId(), 'quantity' => '2', 'unitPrice' => ''],
            ['product' => (string) $this->product('SKU-3336')->getId(), 'quantity' => '1', 'unitPrice' => '80.00'],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertStringContainsString('has been successfully created', $this->alerts($this->client->getCrawler()));

        $this->refresh();
        $order = $this->entityManager()->getRepository(Order::class)->findOneBy(['reference' => 'PO-TEST-1']);
        self::assertInstanceOf(Order::class, $order);
        self::assertGreaterThan(10482, $order->getNumber(), 'the next number');
        self::assertSame('858.00', $order->getTotal(), '2 x 389.00 at the list price + 80.00');
        self::assertSame('Keller Druck AG', $order->getDeliveryAddress()?->getRecipient(), 'the customer\'s address, as the form left it empty');
    }

    public function testAnOrderWithoutItemsIsRefused(): void
    {
        $this->logIn('marco');
        $page = $this->client->request('GET', '/admin/app/order/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[customer]')]->setValue((string) $this->customer('Keller Druck AG')->getId());

        $page = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('An order needs at least one item.', $page->text());
    }

    public function testSaveChangesOfAnOrder(): void
    {
        $order = $this->order(10300);
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $order->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $this->select($form, '[shippingMethod]', 'pickup');
        $form[$this->fieldName($form, '[internalNote]')]->setValue('Customer collects at 7:00.');
        // the delivery address, an embedded admin form
        $form[$this->fieldName($form, '[deliveryAddress][recipient]')]->setValue('Site Seefeld, Hofer Bau AG');
        $form[$this->fieldName($form, '[deliveryAddress][street]')]->setValue('Seefeldstrasse 40');
        $form[$this->fieldName($form, '[deliveryAddress][postalCode]')]->setValue('8008');
        $form[$this->fieldName($form, '[deliveryAddress][city]')]->setValue('Zürich');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertStringContainsString('has been successfully updated', $this->alerts($this->client->getCrawler()));
        $this->refresh();
        self::assertSame(ShippingMethod::Pickup, $this->order(10300)->getShippingMethod());
        self::assertSame('Customer collects at 7:00.', $this->order(10300)->getInternalNote());
        self::assertSame('Seefeldstrasse 40, 8008 Zürich', \sprintf('%s, %s %s', $this->order(10300)->getDeliveryAddress()?->getStreet(), $this->order(10300)->getDeliveryAddress()?->getPostalCode(), $this->order(10300)->getDeliveryAddress()?->getCity()));
    }

    public function testEditTheStatusInTheList(): void
    {
        $order = $this->order(10290);
        $order->setStatus(OrderStatus::Pending);
        $order->setShippedAt(null);
        $this->entityManager()->flush();

        $this->logIn('marco');
        $this->inlineEdit($order, 'status', 'paid');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Paid', (string) json_decode((string) $this->client->getResponse()->getContent()));
        $this->refresh();
        self::assertSame(OrderStatus::Paid, $this->order(10290)->getStatus());
    }

    public function testInlineEditingValidatesTheOrder(): void
    {
        $order = $this->order(10291);
        $order->setStatus(OrderStatus::Paid);
        $order->setShippedAt(null);
        $this->entityManager()->flush();

        $this->logIn('marco');
        $this->inlineEdit($order, 'status', 'shipped');

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString('A shipped order needs the date of the shipment.', (string) $this->client->getResponse()->getContent());
    }

    public function testTheBatchActionShipsThePaidOrders(): void
    {
        $paid = $this->order(10292);
        $paid->setStatus(OrderStatus::Paid);
        $paid->setShippedAt(null);
        $pending = $this->order(10293);
        $pending->setStatus(OrderStatus::Pending);
        $pending->setShippedAt(null);
        $this->entityManager()->flush();

        $this->logIn('marco');
        $list = $this->client->request('GET', '/admin/app/order/list');
        $form = $list->filter('form[action*="/admin/app/order/batch"]')->form();
        $this->client->request('POST', $form->getUri(), [
            'action'             => 'ship',
            'idx'                => [(string) $paid->getId(), (string) $pending->getId()],
            'all_elements'       => false,
            '_vivace_csrf_token' => $form->get('_vivace_csrf_token')->getValue(),
        ]);

        // the question first, then the action
        self::assertResponseIsSuccessful();
        $confirmation = $this->client->getCrawler()->selectButton('Yes, execute')->form();
        $this->client->submit($confirmation);
        self::assertResponseRedirects();
        $page = $this->client->followRedirect();

        self::assertStringContainsString('Orders marked as shipped: 1', $this->alerts($page));
        self::assertStringContainsString('Orders not paid yet, left as they are: 1', $this->alerts($page));
        $this->refresh();
        self::assertSame(OrderStatus::Shipped, $this->order(10292)->getStatus());
        self::assertSame('00', $this->order(10292)->getShippedAt()?->format('s'), 'a whole minute, as in the form');
        self::assertSame(OrderStatus::Pending, $this->order(10293)->getStatus());
    }

    public function testTheDeliveryNote(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', \sprintf('/admin/app/order/%d/delivery-note', $this->order(10482)->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Delivery note');
        self::assertStringContainsString('SKU-0907', $page->filter('table')->text());
        self::assertStringContainsString('Deliver to site entrance B', $page->text());
        self::assertSelectorExists('script[src$="js/print.js"]');
    }

    public function testTheOrdersOfACustomer(): void
    {
        $customer = $this->customer('Meyer Haustechnik AG');
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/customer/%d/order/list', $customer->getId()));

        self::assertResponseIsSuccessful();
        $rows = $page->filter('table.vivace-ba-list tbody tr');
        self::assertSame(min($customer->getOrders()->count(), 25), $rows->count());
        self::assertStringContainsString('#10476', $rows->text());
        self::assertStringNotContainsString('Hofer Bau AG', $page->filter('table.vivace-ba-list')->text(), 'only the orders of this customer');
    }

    public function testCreateAnOrderForACustomer(): void
    {
        $customer = $this->customer('Bachmann Gartenbau');
        $this->logIn('marco');
        $page = $this->client->request('GET', \sprintf('/admin/app/customer/%d/order/create', $customer->getId()));
        self::assertResponseIsSuccessful();
        $form = $page->selectButton('btn_create_and_edit')->form();
        self::assertCount(0, $page->filter('[name$="[customer]"]'), 'the customer is given');
        $values = $form->getPhpValues();
        $root   = array_key_first(array_filter($values, 'is_array'));
        \assert(\is_string($root));
        $values[$root]['reference'] = 'Garden of the Müller family';
        $values[$root]['items']     = [['product' => (string) $this->product('SKU-5501')->getId(), 'quantity' => '1', 'unitPrice' => '']];

        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->refresh();
        $order = $this->entityManager()->getRepository(Order::class)->findOneBy(['reference' => 'Garden of the Müller family']);
        self::assertInstanceOf(Order::class, $order);
        self::assertSame('Bachmann Gartenbau', $order->getCustomer()?->getName());
    }

    public function testAddNewAddsARowToTheItems(): void
    {
        $this->logIn('marco');
        $page  = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $this->order(10482)->getId()));
        $field = $page->filter('[data-vivace-association-append-url-value]');
        self::assertCount(1, $field);
        self::assertCount(4, $page->filter('[name$="[_delete]"]'), 'each row can be deleted');

        // what the theme's script posts for "Add new": the form as it is, to the field's append URL
        $form = $page->selectButton('btn_update_and_edit')->form();
        $this->client->request('POST', (string) $field->attr('data-vivace-association-append-url-value'), $form->getPhpValues(), [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseIsSuccessful();
        $rows = new Crawler((string) $this->client->getResponse()->getContent());
        self::assertCount(5, $rows->filter('[data-vivace-autocomplete-name-value$="[product]"]'), 'a fifth row');
    }

    public function testTheProductsOfTheItemsComeFromAnAutocomplete(): void
    {
        $this->logIn('marco');
        $page   = $this->client->request('GET', \sprintf('/admin/app/order/%d/edit', $this->order(10482)->getId()));
        $params = json_decode((string) $page->filter('[data-vivace-autocomplete-name-value$="[items][0][product]"]')->attr('data-vivace-autocomplete-params-value'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($params);

        $this->client->request('GET', '/admin/core/get-autocomplete-items', $params + ['q' => 'laser'], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseIsSuccessful();
        $labels = array_column(json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR)['items'], 'label');
        self::assertContains('SKU-3310 Laser level', $labels);
    }

    /**
     * The titles of the groups (cards) of a form or show page, in their order.
     *
     * @return list<string>
     */
    private function groupTitles(Crawler $page): array
    {
        return $page->filter('.card > .card-header > .card-title')->each(static fn (Crawler $title): string => trim($title->text()));
    }

    /**
     * The card of a group of a form or show page, by its title.
     */
    private function group(Crawler $page, string $title): Crawler
    {
        $cards = $page->filter('.card')->reduce(static fn (Crawler $card): bool => 1 === $card->children('.card-header')->count() && $title === trim($card->children('.card-header')->text()));
        self::assertCount(1, $cards, \sprintf('the group "%s"', $title));

        return $cards;
    }

    private function inlineEdit(Order $order, string $field, string $value): void
    {
        $this->client->request('POST', '/admin/core/set-object-field-value', [
            '_vivace_admin' => 'admin.order',
            'context'       => 'list',
            'field'         => $field,
            'objectId'      => (string) $order->getId(),
            'value'         => $value,
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }
}
