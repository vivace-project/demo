<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\DataFixtures;

use App\Entity\Customer;
use App\Entity\User;
use App\Enum\CustomerType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Psr\Clock\ClockInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * About 150 customers: companies of the building trade from all over Switzerland, in German, French and Italian, and
 * private customers. A dozen of them joined in the last 30 days.
 */
final class CustomerFixtures extends Fixture implements DependentFixtureInterface
{
    private const AREA_CODES = ['de' => ['44', '31', '61', '41', '71', '52', '62', '81', '33', '32', '56'], 'fr' => ['21', '22', '26', '32', '27', '24'], 'it' => ['91']];

    private const NEW_CUSTOMERS = 12;

    private Randomizer $random;

    private \DateTimeImmutable $now;

    /** @var array<string, true> */
    private array $names = [];

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->random = new Randomizer(new Xoshiro256StarStar(hash('sha256', 'vivace-demo-customers', true)));
        $this->now    = $this->clock->now();
        $managers     = $this->accountManagers($manager);

        $customers = [];
        foreach (DemoData::FEATURED_CUSTOMERS as $name => [$city, $paymentTerms]) {
            $customers[] = $this->business($name, $city, DemoData::CITIES[$city][1], $paymentTerms);
        }
        while (\count($customers) < DemoData::BUSINESS_CUSTOMER_COUNT) {
            $language = $this->pick(['de' => 80, 'fr' => 14, 'it' => 6]);
            $name     = $this->companyName($language);
            if (isset($this->names[$name])) {
                continue;
            }
            $customers[] = $this->business($name, $this->city($language), $language, (int) $this->pick(['30' => 60, '10' => 15, '60' => 10, '0' => 15]));
        }
        for ($i = 0; $i < DemoData::PRIVATE_CUSTOMER_COUNT; ++$i) {
            $customers[] = $this->private($this->pick(['de' => 80, 'fr' => 14, 'it' => 6]));
        }

        // who joined when: most years ago, a few in the last month (the dashboard counts them)
        $recent = array_flip(\array_slice($this->random->shuffleArray(range(\count(DemoData::FEATURED_CUSTOMERS), \count($customers) - 1)), 0, self::NEW_CUSTOMERS));
        foreach ($customers as $index => $customer) {
            $days = isset($recent[$index]) ? $this->random->getInt(1, 29) : $this->random->getInt(400, 1600);
            $customer->setCreatedAt($this->now->modify(\sprintf('-%d days', $days))->setTime($this->random->getInt(7, 17), $this->random->getInt(0, 59)));
            if ($customer->isBusiness()) {
                $customer->setAccountManager($managers[$this->pick(['marco' => 55, 'sophie' => 25, 'anna' => 10, '' => 10])] ?? null);
            }
        }

        // the numbers follow the date the customers joined
        usort($customers, static fn (Customer $a, Customer $b): int => $a->getCreatedAt() <=> $b->getCreatedAt());
        foreach ($customers as $index => $customer) {
            $customer->setNumber(\sprintf('C-%05d', 10001 + $index));
            $manager->persist($customer);
        }

        $manager->flush();
    }

    /**
     * @return array<string, User>
     */
    private function accountManagers(ObjectManager $manager): array
    {
        $users = [];
        foreach ($manager->getRepository(User::class)->findBy(['username' => ['anna', 'marco', 'sophie']]) as $user) {
            $users[$user->getUsername()] = $user;
        }

        return $users;
    }

    private function business(string $name, string $city, string $language, int $paymentTerms): Customer
    {
        $this->names[$name] = true;
        $customer           = $this->customer(CustomerType::Business, $city, $language);
        $customer->setCompanyName($name);
        $customer->setContactPerson($this->firstName() . ' ' . $this->surname($language));
        $customer->setVatNumber(\sprintf(
            'CHE-%03d.%03d.%03d %s',
            $this->random->getInt(100, 999),
            $this->random->getInt(0, 999),
            $this->random->getInt(0, 999),
            ['de' => 'MWST', 'fr' => 'TVA', 'it' => 'IVA'][$language],
        ));
        $customer->setEmail('info@' . $this->slug($name) . '.example');
        $customer->setPaymentTerms($paymentTerms);
        $customer->setDiscount((int) $this->pick(['0' => 50, '5' => 30, '10' => 15, '15' => 5]));
        $customer->setCreditLimit((string) ($this->random->getInt(1, 10) * 5000));
        $customer->setActive($this->random->getInt(1, 100) > 4);

        return $customer;
    }

    private function private(string $language): Customer
    {
        $customer  = $this->customer(CustomerType::Private, $this->city($language), $language);
        $firstName = $this->firstName();
        $lastName  = $this->surname($language);
        $customer->setFirstName($firstName);
        $customer->setLastName($lastName);
        $customer->setEmail(\sprintf('%s.%s@mail.example', $this->slug($firstName), $this->slug($lastName)));
        $customer->setPaymentTerms(0);

        return $customer;
    }

    private function customer(CustomerType $type, string $city, string $language): Customer
    {
        $customer = new Customer();
        $customer->setType($type);
        $streets = DemoData::STREETS_BY_LANGUAGE[$language] ?? DemoData::STREETS;
        $street  = $streets[$this->random->getInt(0, \count($streets) - 1)];
        $number  = $this->random->getInt(1, 140);
        $customer->setStreet('de' === $language ? $street . ' ' . $number : $number . ', ' . $street);
        $customer->setPostalCode(DemoData::CITIES[$city][0]);
        $customer->setCity($city);
        $customer->setLanguage($language);
        $areaCodes = self::AREA_CODES[$language];
        $customer->setPhone(\sprintf('+41 %s 555 %02d %02d', $areaCodes[$this->random->getInt(0, \count($areaCodes) - 1)], $this->random->getInt(10, 99), $this->random->getInt(10, 99)));
        if (1 === $this->random->getInt(1, 12)) {
            $customer->setNotes(['Prefers delivery in the morning.', 'Pays reliably, ask before raising the credit limit.', 'Orders mostly by phone.', 'Interested in a framework contract for next year.'][$this->random->getInt(0, 3)]);
        }

        return $customer;
    }

    private function companyName(string $language): string
    {
        $surname = $this->surname($language);
        if ('de' === $language && 1 === $this->random->getInt(1, 8)) {
            $surname .= ' + ' . $this->surname($language);
        }
        $trades = DemoData::TRADES[$language];
        $trade  = $trades[$this->random->getInt(0, \count($trades) - 1)];
        $forms  = DemoData::LEGAL_FORMS[$language];
        $form   = $forms[$this->random->getInt(0, \count($forms) - 1)];

        // "Brunner Holzbau AG", but "Menuiserie Favre SA" and "Edilizia Bernasconi SA"
        return trim('de' === $language ? "$surname $trade $form" : "$trade $surname $form");
    }

    private function city(string $language): string
    {
        $cities = array_keys(array_filter(DemoData::CITIES, static fn (array $city): bool => $city[1] === $language));

        return $cities[$this->random->getInt(0, \count($cities) - 1)];
    }

    private function surname(string $language): string
    {
        $names = ['fr' => DemoData::SURNAMES_FR, 'it' => DemoData::SURNAMES_IT][$language] ?? DemoData::SURNAMES;

        return $names[$this->random->getInt(0, \count($names) - 1)];
    }

    private function firstName(): string
    {
        return DemoData::FIRST_NAMES[$this->random->getInt(0, \count(DemoData::FIRST_NAMES) - 1)];
    }

    private function slug(string $text): string
    {
        return (new AsciiSlugger())->slug(str_replace('+', '', $text))->lower()->toString();
    }

    /**
     * A key of the map, chosen by its weight.
     *
     * @param array<array-key, int> $weights
     */
    private function pick(array $weights): string
    {
        $roll = $this->random->getInt(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_last($weights);
    }
}
