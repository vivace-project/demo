<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Controller\Admin;

use App\Entity\Invoice;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Vivace\AdminBundle\Controller\CRUDController;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;
use Vivace\AdminLockBundle\Attribute\RefuseWhileLocked;

/**
 * The custom action "Mark as paid" of the invoices, for one invoice and as a batch action.
 *
 * @extends CRUDController<Invoice>
 */
final class InvoiceAdminController extends CRUDController
{
    private const CSRF_INTENTION = 'app.invoice.mark_paid';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * GET asks, POST marks the invoice as paid. While someone else has the invoice's edit page open, the lock bundle
     * refuses the action before it runs (RefuseWhileLocked), as it refuses deleting.
     */
    #[RefuseWhileLocked(access: 'markPaid')]
    public function markPaidAction(Request $request): Response
    {
        $invoice = $this->assertObjectExists($request, true);
        \assert($invoice instanceof Invoice);
        $this->admin->checkAccess('markPaid', $invoice);

        if ($invoice->isPaid()) {
            $this->addFlash('vivace_flash_info', $this->trans('Invoice %number% is paid already.', ['%number%' => $invoice->getNumber()], 'messages'));

            return new RedirectResponse($this->admin->generateObjectUrl('show', $invoice));
        }

        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->renderWithExtraParams('admin/invoice/mark_paid.html.twig', [
                'object'     => $invoice,
                'action'     => 'mark_paid',
                'csrf_token' => $this->getCsrfToken(self::CSRF_INTENTION),
            ]);
        }

        $this->validateCsrfToken($request, self::CSRF_INTENTION);
        $invoice->markPaid($this->clock->now()->setTime(0, 0));
        $this->admin->update($invoice);
        $this->addFlash('vivace_flash_success', $this->trans('Invoice %number% is marked as paid.', ['%number%' => $invoice->getNumber()], 'messages'));

        return new RedirectResponse($this->admin->generateObjectUrl('show', $invoice));
    }

    /**
     * @param ProxyQueryInterface<Invoice> $query
     */
    public function batchActionMarkPaid(ProxyQueryInterface $query): RedirectResponse
    {
        $this->admin->checkAccess('markPaid');

        $today = $this->clock->now()->setTime(0, 0);
        $count = 0;
        foreach ($query->execute() as $invoice) {
            if (!$invoice->isPaid()) {
                $invoice->markPaid($today);
                $this->admin->update($invoice);
                ++$count;
            }
        }

        $this->addFlash('vivace_flash_success', $this->trans('Invoices marked as paid: %count%', ['%count%' => $count], 'messages'));

        return $this->redirectToList();
    }
}
