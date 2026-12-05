<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Controller\Admin;

use App\Admin\GuardsDeletion;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vivace\AdminBundle\Controller\CRUDController;

/**
 * The controller of the admins whose records other records refer to (customers, products, categories): deleting one
 * that is still referred to is refused with a message that says what to do instead, before the database would refuse
 * it with an error.
 *
 * @extends CRUDController<object>
 */
final class GuardedDeleteController extends CRUDController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    protected function preDelete(Request $request, object $object): ?Response
    {
        $admin = $this->admin;
        if (!$admin instanceof GuardsDeletion) {
            return null;
        }

        $reason = $admin->whyNotDeletable($object);
        if (null === $reason) {
            return null;
        }

        $this->addFlash('vivace_flash_error', $reason->trans($this->translator));

        return new RedirectResponse($admin->generateObjectUrl('show', $object));
    }
}
