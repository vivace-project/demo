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
 * Companies buy on invoice with payment terms, private customers pay in advance.
 */
enum CustomerType: string implements TranslatableInterface
{
    case Business = 'business';
    case Private  = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Business => 'Business',
            self::Private  => 'Private',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Business => 'secondary',
            self::Private  => 'info',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->label(), [], 'messages', $locale);
    }
}
