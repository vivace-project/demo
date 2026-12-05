<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * An admin whose records may be referred to by others: it tells why a record cannot be deleted
 * (App\Controller\Admin\GuardedDeleteController asks before deleting).
 */
interface GuardsDeletion
{
    /**
     * Why the record cannot be deleted, null if it can.
     */
    public function whyNotDeletable(object $object): ?TranslatableInterface;
}
