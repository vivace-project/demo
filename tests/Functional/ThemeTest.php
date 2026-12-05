<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The AdminLTE theme as the demo configures it: the skin with Vivace's colors, the logo, the login page and the error
 * pages on the theme's layouts.
 */
final class ThemeTest extends WebTestCase
{
    public function testTheColorsOfTheSkinAreServedWithoutLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/theme/custom-colors.css');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/css', (string) $client->getResponse()->headers->get('Content-Type'));
        $css = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('--bs-brand:#08705f', $css);
        self::assertStringContainsString('.text-bg-pending', $css);
    }

    public function testTheLoginPageHasTheLogoAndThePrimaryColor(): void
    {
        $client = self::createClient();
        $page   = $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSame('brand', $page->filter('html')->attr('data-lte-primary'));
        self::assertCount(1, $page->filter('img[src*="images/vivace-mark.svg"]'));
    }

    public function testTheErrorPagesAreTheThemes(): void
    {
        // Symfony shows its error pages only without debug
        $client = self::createClient(['debug' => false]);
        $page   = $client->request('GET', '/login/missing');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('body', '404');
        self::assertCount(1, $page->filter('img[src*="images/vivace-mark.svg"]'), 'the logo of the theme\'s error page');
    }
}
