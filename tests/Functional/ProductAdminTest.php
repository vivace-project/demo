<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Product;

/**
 * The product admin: the mosaic view with the drawn pictures, inline editing in the list, the category in the modal
 * of the list widget, the accessories (many-to-many autocomplete) and the preview of the product card.
 */
final class ProductAdminTest extends DemoWebTestCase
{
    public function testTheMosaicViewShowsAPictureOfEachProduct(): void
    {
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/app/product/list', ['_list_mode' => 'mosaic']);

        self::assertResponseIsSuccessful();
        $pictures = $page->filter('.mosaic-box img');
        self::assertCount(25, $pictures);
        self::assertStringStartsWith('data:image/svg+xml;base64,', (string) $pictures->first()->attr('src'));
        self::assertStringContainsString('SKU-0907 Scaffolding set', $page->filter('.mosaic-box')->text());
    }

    public function testOnlyTheProductsHaveTheMosaicView(): void
    {
        $this->logIn('anna');
        $products = $this->client->request('GET', '/admin/app/product/list');
        $orders   = $this->client->request('GET', '/admin/app/order/list');

        self::assertGreaterThan(0, $products->filter('a[href*="_list_mode=mosaic"]')->count());
        self::assertCount(0, $orders->filter('a[href*="_list_mode=mosaic"]'));
    }

    public function testEditPriceStockAndActiveInTheList(): void
    {
        $product = $this->product('SKU-2230');
        $this->logIn('lukas');

        foreach (['price' => '17.50', 'stock' => '7', 'active' => '0'] as $field => $value) {
            $this->client->request('POST', '/admin/core/set-object-field-value', [
                '_vivace_admin' => 'admin.product',
                'context'       => 'list',
                'field'         => $field,
                'objectId'      => (string) $product->getId(),
                'value'         => $value,
            ], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseIsSuccessful();
        }

        $this->refresh();
        $product = $this->product('SKU-2230');
        self::assertSame('17.50', $product->getPrice());
        self::assertSame(7, $product->getStock());
        self::assertFalse($product->isActive());
        $page = $this->client->request('GET', '/admin/app/product/list', ['filter' => ['sku' => ['value' => '2230']]]);
        self::assertSelectorExists('.badge.text-bg-pending', 'marked as low on stock');
        unset($page);
    }

    public function testSaveAProductWithItsCategoryAndAccessories(): void
    {
        $product = $this->product('SKU-1126');
        $this->logIn('lukas');
        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $product->getId()));
        self::assertCount(1, $page->filter('[data-vivace-association-mode-value="list"]'), 'the category in the list widget');
        $form   = $page->selectButton('btn_update_and_edit')->form();
        $values = $form->getPhpValues();
        $root   = array_key_first(array_filter($values, 'is_array'));
        \assert(\is_string($root));
        $values[$root]['description'] = 'Pendulum action in four steps, now with a dust extraction adapter.';
        $values[$root]['accessories'] = [(string) $this->product('SKU-1142')->getId(), (string) $this->product('SKU-6606')->getId()];

        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->refresh();
        $product = $this->product('SKU-1126');
        self::assertStringContainsString('dust extraction', (string) $product->getDescription());
        self::assertSame(['SKU-1142', 'SKU-6606'], $product->getAccessories()->map(static fn (Product $accessory): string => $accessory->getSku())->getValues());
    }

    public function testThePreviewShowsTheProductCardBeforeSaving(): void
    {
        $product = $this->product('SKU-3322');
        $this->logIn('lukas');
        $page = $this->client->request('GET', \sprintf('/admin/app/product/%d/edit', $product->getId()));
        $form = $page->selectButton('btn_preview')->form();
        $form[$this->fieldName($form, '[name]')]->setValue('Measuring tape 10 m');

        $preview = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Measuring tape 10 m', $preview->filter('.vivace-ba-preview')->text());
        self::assertCount(1, $preview->selectButton('btn_preview_approve'));
        $this->refresh();
        self::assertSame('Measuring tape 8 m', $this->product('SKU-3322')->getName(), 'not saved yet');
    }

    public function testAProductInOrdersCannotBeDeleted(): void
    {
        $product = $this->product('SKU-0907');
        $this->logIn('lukas');
        $this->client->request('GET', \sprintf('/admin/app/product/%d/delete', $product->getId()));

        self::assertResponseRedirects(\sprintf('/admin/app/product/%d/show', $product->getId()));
        $page = $this->client->followRedirect();
        self::assertStringContainsString('is in orders and cannot be deleted', $this->alerts($page));
    }

    public function testCreateAProduct(): void
    {
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/app/product/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[sku]')]->setValue('SKU-9001');
        $form[$this->fieldName($form, '[name]')]->setValue('Laser glasses');
        $form[$this->fieldName($form, '[category]')]->setValue((string) $this->product('SKU-3310')->getCategory()?->getId());
        $form[$this->fieldName($form, '[price]')]->setValue('24.90');
        $form[$this->fieldName($form, '[stock]')]->setValue('40');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        self::assertSame('Measuring', $this->product('SKU-9001')->getCategory()?->getName());
    }

    public function testAnSkuNeedsItsFormat(): void
    {
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/app/product/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[sku]')]->setValue('9002');
        $form[$this->fieldName($form, '[name]')]->setValue('No SKU');

        $page = $this->client->submit($form);

        self::assertStringContainsString('An SKU looks like "SKU-0907".', $page->text());
    }
}
