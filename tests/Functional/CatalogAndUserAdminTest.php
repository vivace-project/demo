<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Entity\User;

/**
 * Saving categories and users; a new user can log in with the password the administrator gave, and the export of the
 * users leaves out their password hashes.
 */
final class CatalogAndUserAdminTest extends DemoWebTestCase
{
    public function testCreateACategoryInASection(): void
    {
        $tools = $this->entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Tools']);
        self::assertInstanceOf(Category::class, $tools);
        $this->logIn('lukas');
        $page = $this->client->request('GET', '/admin/app/category/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[name]')]->setValue('Garden tools');
        $this->select($form, '[parent]', (string) $tools->getId());
        $form[$this->fieldName($form, '[color]')]->setValue('#5f7f0f');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        $category = $this->entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Garden tools']);
        self::assertInstanceOf(Category::class, $category);
        self::assertSame('Tools › Garden tools', $category->getPath());
        self::assertSame('#5F7F0F', $category->getColor());
    }

    public function testACategoryWithProductsCannotBeDeleted(): void
    {
        $measuring = $this->entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Measuring']);
        self::assertInstanceOf(Category::class, $measuring);
        $this->logIn('lukas');
        $this->client->request('GET', \sprintf('/admin/app/category/%d/delete', $measuring->getId()));

        self::assertResponseRedirects();
        self::assertStringContainsString('still has products or categories', $this->alerts($this->client->followRedirect()));
    }

    public function testCreateAUserWhoCanLogIn(): void
    {
        $this->logIn('anna');
        $page = $this->client->request('GET', '/admin/app/user/create');
        $form = $page->selectButton('btn_create_and_edit')->form();
        $form[$this->fieldName($form, '[fullName]')]->setValue('Jonas Wenger');
        $form[$this->fieldName($form, '[username]')]->setValue('jonas');
        $form[$this->fieldName($form, '[email]')]->setValue('jonas.wenger@example.com');
        $form[$this->fieldName($form, '[plainPassword]')]->setValue('secret-jonas');
        $values = $form->getPhpValues();
        $root   = array_key_first(array_filter($values, 'is_array'));
        \assert(\is_string($root));
        $values[$root]['assignedRoles'] = ['ROLE_ACCOUNTING'];

        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseRedirects();

        $this->client->getCookieJar()->clear();
        $login = $this->client->request('GET', '/login');
        $this->client->submit($login->selectButton('Log in')->form(['_username' => 'jonas', '_password' => 'secret-jonas']));
        self::assertResponseRedirects('/admin/dashboard');
        $this->client->request('GET', '/admin/app/invoice/list');
        self::assertResponseIsSuccessful();
    }

    public function testEditingAUserKeepsThePassword(): void
    {
        $hash = $this->user('lukas')->getPassword();
        $this->logIn('anna');
        $page = $this->client->request('GET', \sprintf('/admin/app/user/%d/edit', $this->user('lukas')->getId()));
        $form = $page->selectButton('btn_update_and_edit')->form();
        $form[$this->fieldName($form, '[email]')]->setValue('lukas.brunner@example.org');

        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->refresh();
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => 'lukas']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('lukas.brunner@example.org', $user->getEmail());
        self::assertSame($hash, $user->getPassword());
    }

    public function testTheExportOfTheUsersHasNoPasswords(): void
    {
        $hash = $this->user('anna')->getPassword();
        $this->logIn('anna');
        $this->client->request('GET', '/admin/app/user/export', ['format' => 'json']);

        $content = (string) $this->client->getInternalResponse()->getContent();
        $rows    = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        self::assertIsArray($rows[0] ?? null);
        self::assertSame(['Name', 'Username', 'Email', 'Roles', 'Enabled', 'Pilot', 'Last login'], array_keys($rows[0]));
        self::assertStringNotContainsString($hash, $content);
    }
}
