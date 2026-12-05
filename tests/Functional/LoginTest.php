<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\DataFixtures\DemoData;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The login form of the demo users, as the README lists them.
 */
final class LoginTest extends DemoWebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function users(): iterable
    {
        yield 'administrator' => ['anna', 'Anna Meier'];
        yield 'sales' => ['marco', 'Marco Bernasconi'];
        yield 'second sales' => ['sophie', 'Sophie Rochat'];
        yield 'accounting' => ['petra', 'Petra Schneider'];
        yield 'catalog' => ['lukas', 'Lukas Brunner'];
    }

    #[DataProvider('users')]
    public function testADemoUserLogsInWithThePasswordOfTheReadme(string $username, string $fullName): void
    {
        $this->submitLogin($username, DemoData::PASSWORD);

        self::assertResponseRedirects('/admin/dashboard');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.user-menu', $fullName);
        self::assertNotNull($this->user($username)->getLastLoginAt(), 'the last login is noted');
    }

    public function testTheStartPageLeadsToTheDashboard(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/admin/dashboard');
    }

    public function testVisitorsGetTheLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
        $page = $this->client->followRedirect();
        self::assertSelectorExists('form input[name="_username"]');
        self::assertStringContainsString('anna', $page->filter('.login-box')->text(), 'the login page lists the demo users');
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $this->submitLogin('anna', 'wrong');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Invalid credentials');
    }

    public function testADisabledUserCannotLogIn(): void
    {
        $this->submitLogin('nina', DemoData::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Your account is disabled.');
    }

    public function testLogOut(): void
    {
        $this->logIn('marco');
        $this->client->request('GET', '/logout');

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/admin/dashboard');
        self::assertResponseRedirects('/login');
    }

    private function submitLogin(string $username, string $password): void
    {
        $page = $this->client->request('GET', '/login');
        $this->client->submit($page->selectButton('Log in')->form(['_username' => $username, '_password' => $password]));
    }
}
