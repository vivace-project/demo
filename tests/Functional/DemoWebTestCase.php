<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\InvoiceStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

/**
 * The base of the functional tests: a browser that logs in as the demo users, each user with a session of their own
 * (as two people in two browsers), and access to the demo data.
 */
abstract class DemoWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    private ?string $user = null;

    /** @var array<string, list<Cookie>> */
    private array $sessions = [];

    /** @var array<string, array{?string, ?string}> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();

        // the record locks of one test must not keep the next one out
        $locks = self::getContainer()->get('app.locks');
        self::assertInstanceOf(CacheItemPoolInterface::class, $locks);
        $locks->clear();
    }

    /**
     * Continues as the given user in the given browser, with the session this user had there before in this test, or
     * a new one.
     */
    protected function logIn(string $username, string $browser = 'browser'): void
    {
        $cookieJar = $this->client->getCookieJar();
        if (null !== $this->user) {
            $this->sessions[$this->user] = array_values($cookieJar->all());
        }
        $cookieJar->clear();
        $this->user = $username . ' in ' . $browser;

        if (isset($this->sessions[$this->user])) {
            foreach ($this->sessions[$this->user] as $cookie) {
                $cookieJar->set($cookie);
            }

            return;
        }

        $this->client->loginUser($this->user($username));
    }

    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    protected function user(string $username): User
    {
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    protected function order(int $number): Order
    {
        $order = $this->entityManager()->getRepository(Order::class)->findOneBy(['number' => $number]);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    protected function customer(string $name): Customer
    {
        $customer = $this->entityManager()->getRepository(Customer::class)->findOneBy(['companyName' => $name]);
        self::assertInstanceOf(Customer::class, $customer);

        return $customer;
    }

    protected function product(string $sku): Product
    {
        $product = $this->entityManager()->getRepository(Product::class)->findOneBy(['sku' => $sku]);
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }

    /**
     * An open invoice that no other test touches: the n-th of the open ones, by number.
     */
    protected function openInvoice(int $index): Invoice
    {
        $invoice = $this->entityManager()->getRepository(Invoice::class)->createQueryBuilder('i')
            ->where('i.status = :open')
            ->setParameter('open', InvoiceStatus::Open)
            ->orderBy('i.number', \SortDirection::Ascending)
            ->setFirstResult($index)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        self::assertInstanceOf(Invoice::class, $invoice);

        return $invoice;
    }

    /**
     * Forgets what the entity manager of the test has loaded, so that the next lookup reads what a request saved.
     */
    protected function refresh(): void
    {
        $this->entityManager()->clear();
    }

    /**
     * The name of a field of an admin form, whose root has a random name: "[status]" gives "s6b14398b19c16[status]".
     */
    protected function fieldName(Form $form, string $suffix): string
    {
        foreach (array_keys($form->all()) as $name) {
            if (str_ends_with($name, $suffix)) {
                return $name;
            }
        }

        self::fail(\sprintf('The form has no field "%s".', $suffix));
    }

    /**
     * Chooses an option of a select box or of radio buttons of an admin form.
     */
    protected function select(Form $form, string $suffix, string $value): void
    {
        $field = $form->get($this->fieldName($form, $suffix));
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($value);
    }

    /**
     * The texts of the flash messages and other alerts of a page.
     */
    protected function alerts(Crawler $page): string
    {
        return implode("\n", $page->filter('.alert')->each(static fn (Crawler $alert): string => trim($alert->text())));
    }

    /**
     * Sets an environment variable for the requests of the test; the kernel reads it anew for each request.
     */
    protected function setEnv(string $name, string $value): void
    {
        $this->previousEnv[$name] ??= [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    protected function tearDown(): void
    {
        foreach ($this->previousEnv as $name => [$env, $server]) {
            if (null === $env) {
                unset($_ENV[$name]);
            }
            else {
                $_ENV[$name] = $env;
            }
            if (null === $server) {
                unset($_SERVER[$name]);
            }
            else {
                $_SERVER[$name] = $server;
            }
        }
        $this->previousEnv = [];

        parent::tearDown();
    }
}
