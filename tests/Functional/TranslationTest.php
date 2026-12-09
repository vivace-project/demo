<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

/**
 * The language switch in the header: the admin in German, with Vivace's and the theme's texts, the demo's labels, and
 * amounts and dates as Swiss users write them.
 */
final class TranslationTest extends DemoWebTestCase
{
    public function testSwitchToGerman(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/admin/app/order/list');
        $this->client->request('GET', '/locale/de', [], [], ['HTTP_REFERER' => 'http://localhost/admin/app/order/list']);

        self::assertResponseRedirects('http://localhost/admin/app/order/list');
        $page = $this->client->followRedirect();

        self::assertSame('de', $page->filter('html')->attr('lang'));
        $text = $page->text();
        self::assertStringContainsString('Bestellungen', $page->filter('h1')->text());
        self::assertStringContainsString('Bestelldatum', $text, 'a label of the demo');
        self::assertStringContainsString('Versandt', $text, 'an order status');
        self::assertStringContainsString('Erweiterte Filter', $text, 'a text of Vivace');
        // the separator is ICU's: U+2019 in older versions of its data, the apostrophe in newer ones
        $separator = (new \NumberFormatter('de_CH', \NumberFormatter::CURRENCY))->getSymbol(\NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL);
        self::assertMatchesRegularExpression('/CHF[\s\x{a0}]4' . preg_quote($separator, '/') . '820\.00/u', $text, 'an amount, with the Swiss thousands separator');
        self::assertMatchesRegularExpression('/\d{1,2}\. \w+\.? 20\d\d, \d\d:\d\d/u', $text, 'a date');
    }

    public function testTheDashboardInGerman(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/locale/de');
        $page = $this->client->request('GET', '/admin/dashboard');

        self::assertStringContainsString('Offene Bestellungen', $page->text());
        self::assertStringContainsString('Verkauf', $page->filter('.app-sidebar')->text());
        self::assertStringContainsString('Auswertungen', $page->filter('.app-sidebar')->text());
    }

    public function testOnlyTheOfferedLanguages(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/locale/fr');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheSwitchDoesNotLeadToOtherSites(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/locale/en', [], [], ['HTTP_REFERER' => 'https://example.com/']);

        self::assertResponseRedirects('/admin/dashboard');
    }
}
