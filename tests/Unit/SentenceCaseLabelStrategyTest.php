<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Unit;

use App\Admin\SentenceCaseLabelStrategy;
use PHPUnit\Framework\TestCase;

final class SentenceCaseLabelStrategyTest extends TestCase
{
    public function testLabelsInSentenceCase(): void
    {
        $strategy = new SentenceCaseLabelStrategy();

        self::assertSame('Shipping method', $strategy->getLabel('shippingMethod', 'form', 'label'));
        self::assertSame('Order list', $strategy->getLabel('Order_list', 'breadcrumb', 'link'));
        self::assertSame('Customer type', $strategy->getLabel('customer.type', 'filter', 'label'));
        self::assertSame('Postal code', $strategy->getLabel('postal_code'));
    }
}
