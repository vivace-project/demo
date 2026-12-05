<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

/**
 * The orders of one customer: OrderAdmin as a child admin of CustomerAdmin (/admin/app/customer/{id}/order/list). The
 * list shows only the customer's orders, a new order belongs to the customer, and the customer's column, filter and
 * field are left out (OrderAdmin checks isChild()).
 */
final class CustomerOrderAdmin extends OrderAdmin
{
    /**
     * As a child admin "order" below the customer (routes admin_app_customer_order_*). Vivace registers the routes of
     * every admin on its own as well; there they must take neither the routes of OrderAdmin, which would be generated
     * from the same class, nor the names of the child's routes.
     */
    protected function generateBaseRoutePattern(bool $isChildAdmin = false): string
    {
        return $isChildAdmin ? 'order' : '/app/orders-of-customers';
    }

    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return $isChildAdmin ? 'order' : 'admin_app_orders_of_customers';
    }
}
