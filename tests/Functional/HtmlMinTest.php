<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use Symfony\Component\Dotenv\Dotenv;

/**
 * HtmlMin's response listener: on with HTML_MINIFY, which .env.prod sets for the prod environment.
 */
final class HtmlMinTest extends DemoWebTestCase
{
    public function testThePagesAreMinifiedWhenHtmlMinifyIsOn(): void
    {
        $this->setEnv('HTML_MINIFY', '1');
        $this->logIn('marco');
        $this->client->request('GET', '/admin/app/order/list');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertDoesNotMatchRegularExpression('/>\n\s+</', $html, 'no indentation between the elements');
        self::assertStringContainsString('#10482', $html);
    }

    public function testThePagesAreLeftAloneWhenHtmlMinifyIsOff(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/admin/app/order/list');

        self::assertMatchesRegularExpression('/>\n\s+</', (string) $this->client->getResponse()->getContent());
    }

    public function testTheProdEnvironmentSwitchesItOn(): void
    {
        $values = (new Dotenv())->parse((string) file_get_contents(\dirname(__DIR__, 2) . '/.env.prod'));

        self::assertSame('1', $values['HTML_MINIFY'] ?? null);
    }

    public function testDownloadsAreNotTouched(): void
    {
        $this->setEnv('HTML_MINIFY', '1');
        $this->logIn('anna');
        $this->client->request('GET', '/admin/sales-report.csv');

        self::assertStringContainsString("\r\n", (string) $this->client->getResponse()->getContent());
    }
}
