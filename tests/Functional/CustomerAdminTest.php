<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Enum\CustomerType;

/**
 * The customer admin: the fields that follow the customer type (ChoiceFieldMaskType), saving companies and private
 * customers, inline editing of "active" and the customer autocomplete of the orders.
 */
final class CustomerAdminTest extends DemoWebTestCase
{
    public function testTheTypeShowsTheFieldsOfACompanyOrOfAPerson(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', '/admin/app/customer/create');

        $mask = $page->filter('[data-controller~="vivace-choice-field-mask"]');
        self::assertCount(1, $mask);
        $map = (string) $mask->attr('data-vivace-choice-field-mask-map-value');
        self::assertStringContainsString('companyName', $map);
        self::assertStringContainsString('firstName', $map);
    }

    public function testCreateACompany(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', '/admin/app/customer/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $this->select($form, '[type]', 'business');
        $form[$this->fieldName($form, '[companyName]')]->setValue('Brunner Solar AG');
        $form[$this->fieldName($form, '[vatNumber]')]->setValue('CHE-123.456.789 MWST');
        $form[$this->fieldName($form, '[email]')]->setValue('info@brunner-solar.example');
        $form[$this->fieldName($form, '[street]')]->setValue('Werkstrasse 12');
        $form[$this->fieldName($form, '[postalCode]')]->setValue('3600');
        $form[$this->fieldName($form, '[city]')]->setValue('Thun');
        $form[$this->fieldName($form, '[discount]')]->setValue('5');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        $customer = $this->customer('Brunner Solar AG');
        self::assertMatchesRegularExpression('/^C-\d{5}$/', $customer->getNumber());
        self::assertSame(5, $customer->getDiscount());
        self::assertSame(CustomerType::Business, $customer->getType());
    }

    public function testCreateAPrivateCustomer(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', '/admin/app/customer/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $this->select($form, '[type]', 'private');
        $form[$this->fieldName($form, '[firstName]')]->setValue('Laura');
        $form[$this->fieldName($form, '[lastName]')]->setValue('Testfrau');
        $form[$this->fieldName($form, '[email]')]->setValue('laura@mail.example');
        $form[$this->fieldName($form, '[street]')]->setValue('Rosenweg 3');
        $form[$this->fieldName($form, '[postalCode]')]->setValue('8004');
        $form[$this->fieldName($form, '[city]')]->setValue('Zürich');
        $this->select($form, '[paymentTerms]', '0');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        $customer = $this->entityManager()->getRepository(Customer::class)->findOneBy(['lastName' => 'Testfrau']);
        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Laura Testfrau', $customer->getName());
    }

    public function testACompanyNeedsAName(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', '/admin/app/customer/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $this->select($form, '[type]', 'business');
        $form[$this->fieldName($form, '[vatNumber]')]->setValue('123');
        $form[$this->fieldName($form, '[email]')]->setValue('info@nameless.example');

        $page = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('A company needs a name.', $page->text());
        self::assertStringContainsString('A Swiss VAT number looks like', $page->text());
    }

    public function testSaveChangesOfACustomer(): void
    {
        $customer = $this->customer('Keller Druck AG');
        $this->logIn('sophie');
        $page = $this->client->request('GET', \sprintf('/admin/app/customer/%d/edit', $customer->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[phone]')]->setValue('+41 52 555 10 20');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        self::assertSame('+41 52 555 10 20', $this->customer('Keller Druck AG')->getPhone());
    }

    public function testEditActiveInTheList(): void
    {
        $customer = $this->customer('Zürcher Velowerk GmbH');
        $this->logIn('sophie');
        $this->client->request('POST', '/admin/core/set-object-field-value', [
            '_vivace_admin' => 'admin.customer',
            'context'       => 'list',
            'field'         => 'active',
            'objectId'      => (string) $customer->getId(),
            'value'         => '0',
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseIsSuccessful();
        $this->refresh();
        self::assertFalse($this->customer('Zürcher Velowerk GmbH')->isActive());
    }

    public function testTheShowPageListsTheLatestOrders(): void
    {
        $this->logIn('sophie');
        $page = $this->client->request('GET', \sprintf('/admin/app/customer/%d/show', $this->customer('Hofer Bau AG')->getId()));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('#10482', $page->text());
        self::assertCount(1, $page->filter('a[href$="/order/list"]')->reduce(static fn ($link): bool => str_contains($link->text(), 'orders')));
    }

    public function testACustomerWithOrdersCannotBeDeleted(): void
    {
        $customer = $this->customer('Studer Elektro AG');
        $this->logIn('anna');
        $this->client->request('GET', \sprintf('/admin/app/customer/%d/delete', $customer->getId()));

        self::assertResponseRedirects();
        $page = $this->client->followRedirect();
        self::assertStringContainsString('Studer Elektro AG has orders and cannot be deleted.', $this->alerts($page));
        $this->refresh();
        self::assertNotNull($this->entityManager()->find(Customer::class, $customer->getId()));
    }

    public function testACustomerWithoutOrdersCanBeDeleted(): void
    {
        $customer = new Customer();
        $customer->setNumber('C-99999');
        $customer->setCompanyName('Short Lived AG');
        $customer->setEmail('info@short-lived.example');
        $this->entityManager()->persist($customer);
        $this->entityManager()->flush();

        $this->logIn('anna');
        $page = $this->client->request('GET', \sprintf('/admin/app/customer/%d/delete', $customer->getId()));
        $this->client->submit($page->selectButton('btn_delete')->form());

        self::assertResponseRedirects();
        $this->refresh();
        self::assertNull($this->entityManager()->getRepository(Customer::class)->findOneBy(['number' => 'C-99999']));
    }

    public function testTheCustomerFilterOfTheOrdersSearchesByName(): void
    {
        $this->logIn('sophie');
        $this->client->request('GET', '/admin/core/get-autocomplete-items', [
            '_vivace_admin' => 'admin.order',
            '_context'      => 'filter',
            'field'         => 'customer',
            'q'             => 'velo',
        ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseIsSuccessful();
        $items = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR)['items'];
        self::assertSame(['Zürcher Velowerk GmbH'], array_column($items, 'label'));
    }
}
