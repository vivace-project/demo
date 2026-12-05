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

/**
 * Where an order stands. Vivace's enum field templates translate an enum that is translatable, so the label is the
 * English text and the German one comes from translations/messages.de.yaml.
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Pending   = 'pending';
    case Paid      = 'paid';
    case Shipped   = 'shipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending   => 'Pending',
            self::Paid      => 'Paid',
            self::Shipped   => 'Shipped',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * The name of the badge color, one of the custom colors of the theme (config/packages/vivace_adminlte_theme.yaml).
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending   => 'pending',
            self::Paid      => 'paid',
            self::Shipped   => 'shipped',
            self::Cancelled => 'cancelled',
        };
    }

    /**
     * Open orders still need work: they wait for the payment or for the shipment.
     */
    public function isOpen(): bool
    {
        return self::Pending === $this || self::Paid === $this;
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Pending, self::Paid];
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->label(), [], 'messages', $locale);
    }
}
