<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum ShippingMethod: string implements TranslatableInterface
{
    case Standard = 'standard';
    case Express  = 'express';
    case Freight  = 'freight';
    case Pickup   = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard parcel',
            self::Express  => 'Express delivery',
            self::Freight  => 'Freight forwarding',
            self::Pickup   => 'Pickup at the warehouse',
        };
    }

    /**
     * Only parcels get a tracking number; freight and pickups are booked by phone.
     */
    public function hasTracking(): bool
    {
        return self::Standard === $this || self::Express === $this;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->label(), [], 'messages', $locale);
    }
}
