<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Vivace\AdminBundle\Controller\CRUDController;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;

/**
 * The custom actions of the orders (and of the orders of a customer): the printable delivery note and the batch
 * action "Mark as shipped".
 *
 * @extends CRUDController<Order>
 */
final class OrderAdminController extends CRUDController
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A page to print and pack with the goods; it changes nothing, so the lock does not concern it.
     */
    public function deliveryNoteAction(Request $request): Response
    {
        $order = $this->assertObjectExists($request, true);
        \assert($order instanceof Order);
        $this->admin->checkAccess('deliveryNote', $order);

        return $this->render('admin/order/delivery_note.html.twig', ['order' => $order, 'admin' => $this->admin]);
    }

    /**
     * Ships the selected orders that are paid; the others stay as they are. The lock bundle has already left out the
     * orders someone else is editing.
     *
     * @param ProxyQueryInterface<Order> $query
     */
    public function batchActionShip(ProxyQueryInterface $query): RedirectResponse
    {
        $this->admin->checkAccess('edit');

        // to the minute, as the form edits the shipping time: seconds would get lost on the next save and show as a
        // change in the order's history
        $now     = $this->clock->now();
        $now     = $now->setTime((int) $now->format('G'), (int) $now->format('i'));
        $shipped = 0;
        $skipped = 0;
        foreach ($query->execute() as $order) {
            if (OrderStatus::Paid !== $order->getStatus()) {
                ++$skipped;
                continue;
            }
            $order->ship($now);
            $this->admin->update($order);
            ++$shipped;
        }

        $this->addFlash('vivace_flash_success', $this->trans('Orders marked as shipped: %count%', ['%count%' => $shipped], 'messages'));
        if ($skipped > 0) {
            $this->addFlash('vivace_flash_info', $this->trans('Orders not paid yet, left as they are: %count%', ['%count%' => $skipped], 'messages'));
        }

        return $this->redirectToList();
    }
}
