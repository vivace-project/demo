<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\OrderItem;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Form\Type\ModelAutocompleteType;
use Vivace\AdminBundle\Route\RouteCollectionInterface;

/**
 * An item of an order, edited only as a row of the inline table in the order form (OrderAdmin, group "Items").
 *
 * @extends AbstractAdmin<OrderItem>
 */
final class OrderItemAdmin extends AbstractAdmin
{
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        // the items have no pages of their own, only the routes the order form needs (autocomplete, new rows)
        $collection->clearExcept(['create']);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('product', ModelAutocompleteType::class, [
                'property'             => ['sku', 'name'],
                'minimum_input_length' => 1,
                'placeholder'          => 'SKU or name',
                'btn_add'              => false,
                'attr'                 => ['data-col-width' => '48%'],
            ])
            ->add('quantity', IntegerType::class, ['attr' => ['min' => 1, 'data-col-width' => '16%']])
            ->add('unitPrice', MoneyType::class, [
                'currency' => 'CHF',
                'required' => false,
                'attr'     => ['data-col-width' => '26%'],
            ]);
    }
}
