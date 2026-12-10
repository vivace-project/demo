<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Service;

use App\Entity\Product;
use Vich\UploaderBundle\Templating\Helper\UploaderHelper;

/**
 * The picture of a product: the uploaded one, or else one the demo draws, in the color of the product's category,
 * with the initials of the name and the SKU. As a data URI, a drawn picture needs no route and no file.
 */
final class ProductImage
{
    public function __construct(
        private readonly UploaderHelper $uploads,
    ) {
    }

    /**
     * The URL of the uploaded picture, or the drawn one as a data URI.
     */
    public function url(Product $product): string
    {
        return $this->uploads->asset($product, 'pictureFile') ?? $this->dataUri($product);
    }

    public function dataUri(Product $product): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->svg($product));
    }

    public function svg(Product $product): string
    {
        $color    = $product->getCategory()?->getColor() ?? '#0B8C78';
        $words    = preg_split('/[\s-]+/', $product->getName()) ?: [];
        $initials = '';
        foreach (\array_slice(array_values(array_filter($words)), 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return \sprintf(
            <<<'SVG'
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300" role="img" aria-label="%1$s">
                <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="%2$s"/><stop offset="1" stop-color="%3$s"/></linearGradient></defs>
                <rect width="400" height="300" fill="url(#g)"/>
                <circle cx="340" cy="40" r="120" fill="#fff" fill-opacity=".09"/>
                <circle cx="40" cy="290" r="90" fill="#fff" fill-opacity=".07"/>
                <g fill="#fff" fill-opacity=".35"><polygon points="40,62 64,62 69,76 45,76"/><polygon points="34,94 74,94 79,108 39,108"/><polygon points="55,126 85,126 90,140 60,140"/></g>
                <text x="200" y="178" text-anchor="middle" font-family="'Source Sans 3', Helvetica, Arial, sans-serif" font-size="104" font-weight="700" fill="#fff">%4$s</text>
                <text x="200" y="246" text-anchor="middle" font-family="'Source Sans 3', Helvetica, Arial, sans-serif" font-size="24" letter-spacing="3" fill="#fff" fill-opacity=".85">%5$s</text>
                </svg>
                SVG,
            htmlspecialchars((string) $product, \ENT_XML1 | \ENT_QUOTES),
            $color,
            self::darken($color, 0.35),
            htmlspecialchars($initials, \ENT_XML1),
            htmlspecialchars($product->getSku(), \ENT_XML1),
        );
    }

    private static function darken(string $hex, float $amount): string
    {
        $channels = array_map(
            static fn (string $channel): int => (int) round(hexdec($channel) * (1 - $amount)),
            str_split(ltrim($hex, '#'), 2),
        );

        return vsprintf('#%02X%02X%02X', $channels);
    }
}
