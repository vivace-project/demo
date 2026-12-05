<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Twig;

use App\Entity\Product;
use App\Service\ProductImage;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Amounts and dates in the format of the user's language, for the field templates of the admin (templates/admin/field)
 * and the pages of the demo: "CHF 4,820.00" and "Dec 5, 2026 09:14" in English; in German an apostrophe as thousands
 * separator and "5. Dez. 2026, 09:14", as Swiss users write them.
 */
final readonly class AppExtension
{
    private const PATTERNS = [
        'en' => ['date' => 'MMM d, y', 'datetime' => 'MMM d, y HH:mm'],
        'de' => ['date' => 'd. MMM y', 'datetime' => 'd. MMM y, HH:mm'],
    ];

    public function __construct(
        private RequestStack $requestStack,
        private ProductImage $productImage,
        private string $defaultLocale = 'en',
    ) {
    }

    #[AsTwigFilter('app_money')]
    public function money(string|int|float|null $amount, int $decimals = 2): string
    {
        if (null === $amount || '' === $amount) {
            return '';
        }

        $formatter = new \NumberFormatter($this->formatLocale(), \NumberFormatter::CURRENCY);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);

        return (string) $formatter->formatCurrency((float) $amount, 'CHF');
    }

    #[AsTwigFilter('app_number')]
    public function number(string|int|float $number, int $decimals = 0): string
    {
        $formatter = new \NumberFormatter($this->formatLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);

        return (string) $formatter->format((float) $number);
    }

    #[AsTwigFilter('app_date')]
    public function date(?\DateTimeInterface $date): string
    {
        return null === $date ? '' : $this->format($date, 'date');
    }

    #[AsTwigFilter('app_datetime')]
    public function dateTime(?\DateTimeInterface $date): string
    {
        return null === $date ? '' : $this->format($date, 'datetime');
    }

    #[AsTwigFunction('product_image')]
    public function productImage(Product $product): string
    {
        return $this->productImage->dataUri($product);
    }

    private function format(\DateTimeInterface $date, string $kind): string
    {
        $language = $this->language();

        return (string) \IntlDateFormatter::formatObject($date, self::PATTERNS[$language][$kind], $this->formatLocale());
    }

    private function language(): string
    {
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? $this->defaultLocale;

        return str_starts_with($locale, 'de') ? 'de' : 'en';
    }

    /**
     * Swiss German for numbers in German (the apostrophe as the thousands separator), English as in the mockups.
     */
    private function formatLocale(): string
    {
        return 'de' === $this->language() ? 'de_CH' : 'en';
    }
}
