<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use Vivace\AdminBundle\Translator\LabelTranslatorStrategyInterface;

/**
 * Labels from the names of the fields in sentence case, as the rest of the interface writes them: "shippingMethod"
 * becomes "Shipping method" (Vivace's native strategy would write "Shipping Method"). The label is also the key of
 * its translation in translations/messages.de.yaml.
 */
final class SentenceCaseLabelStrategy implements LabelTranslatorStrategyInterface
{
    public function getLabel(string $label, string $context = '', string $type = ''): string
    {
        $words = preg_replace('~(?<=\w)([A-Z])~', ' $1', str_replace(['_', '.'], ' ', $label)) ?? $label;

        return ucfirst(strtolower(trim(preg_replace('~\s+~', ' ', $words) ?? $words)));
    }
}
