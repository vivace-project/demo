<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\DataFixtures;

use App\Entity\Address;
use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\CustomerType;
use App\Enum\InvoiceStatus;
use App\Enum\OrderStatus;
use App\Enum\ShippingMethod;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Psr\Clock\ClockInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * A year of orders with their items, delivery addresses and invoices, counted back from the moment of loading: more
 * orders lately than a year ago, on working days during office hours. The newest seven are those of the website's
 * screenshots.
 *
 * The orders are planned as arrays first, so that the invoices can be numbered in the order of their dates, and then
 * saved in batches: the unit of work is cleared after each batch, which keeps the load fast on SQLite. Customers and
 * products are referenced by their ids then, without loading them again.
 *
 * @phpstan-type CustomerData array{id: int, business: bool, prepay: bool, terms: int, discount: int, since: \DateTimeImmutable, name: string, street: string, postalCode: string, city: string, weight: float}
 */
final class OrderFixtures extends Fixture implements DependentFixtureInterface
{
    private const BATCH_SIZE = 200;

    private Randomizer $random;

    private \DateTimeImmutable $now;

    private \DateTimeImmutable $day;

    /** @var array<int, CustomerData> */
    private array $customers = [];

    /** @var array<string, array{id: int, price: float, active: bool, weight: float}> */
    private array $products = [];

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function getDependencies(): array
    {
        return [CatalogFixtures::class, CustomerFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        \assert($manager instanceof EntityManagerInterface);
        $this->random = new Randomizer(new Xoshiro256StarStar(hash('sha256', 'vivace-demo-orders', true)));
        $this->now    = $this->clock->now();
        // the day of the newest order: today, unless it is too early for its times (ordered at 09:14, shipped at 10:30),
        // then yesterday
        $this->day = $this->now->setTime(0, 0);
        if ($this->now < $this->day->setTime(10, 35)) {
            $this->day = $this->day->modify('-1 day');
        }
        $this->readCustomers($manager);
        $this->readProducts($manager);

        $plans = [...$this->plannedOrders(), ...$this->featuredOrders()];
        $this->numberInvoices($plans);

        foreach (array_chunk($plans, self::BATCH_SIZE) as $batch) {
            foreach ($batch as $plan) {
                $this->persist($manager, $plan);
            }
            $manager->flush();
            $manager->clear();
        }
    }

    /**
     * The orders before the featured ones, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private function plannedOrders(): array
    {
        $count = DemoData::ORDER_COUNT - \count(DemoData::FEATURED_ORDERS);
        // before the oldest featured order
        $latest   = $this->day->modify('-2 days')->setTime(9, 30);
        $earliest = $this->now->modify('-365 days');
        $span     = $latest->getTimestamp() - $earliest->getTimestamp();

        $dates = [];
        while (\count($dates) < $count) {
            // more orders lately: the chance to keep a date grows from 55 % a year ago to 100 % today
            $share = $this->random->getFloat(0, 1);
            if ($this->random->getFloat(0, 1) > 0.55 + 0.45 * $share) {
                continue;
            }
            $date = $this->officeHours($earliest->modify(\sprintf('+%d seconds', (int) ($share * $span))));
            if ($date <= $latest) {
                $dates[] = $date;
            }
        }
        sort($dates);

        $plans  = [];
        $number = DemoData::LAST_ORDER_NUMBER - \count(DemoData::FEATURED_ORDERS) - $count + 1;
        foreach ($dates as $date) {
            $customer = $this->customerAt($date);
            $plans[]  = $this->plan($number++, $customer, $date, $this->items($customer, $date));
        }

        return $plans;
    }

    /**
     * The orders of the website's screenshots, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private function featuredOrders(): array
    {
        $byName = array_column($this->customers, null, 'name');
        $plans  = [];
        foreach (array_reverse(DemoData::FEATURED_ORDERS, true) as $number => [$name, $status, $days, $time, $items]) {
            $customer        = $byName[$name];
            [$hour, $minute] = array_map(intval(...), explode(':', $time));
            $date            = $this->day->modify(\sprintf('-%d days', $days))->setTime($hour, $minute);
            $lines           = [];
            foreach ($items as $sku => $quantity) {
                $lines[] = [$sku, $quantity, $this->products[$sku]['price']];
            }
            // shipped a fixed time after the order, so the screenshots show the same times after every reset
            $plan = $this->plan($number, $customer, $date, $lines, OrderStatus::from($status), 'shipped' === $status ? $date->modify('+76 minutes') : null);
            if (DemoData::LAST_ORDER_NUMBER === $number) {
                // the order of the form's screenshot
                $plan['reference'] = 'PO-' . $this->now->format('Y') . '-1187';
                $plan['method']    = ShippingMethod::Express;
                $plan['tracking']  = '99.00.481036.20579';
                $plan['note']      = DemoData::NOTES[0];
                // delivered to the customer's address: the draw before would depend on the time of the reset
                $plan['address']   = null;
            }
            $plans[] = $plan;
        }

        return $plans;
    }

    /**
     * What happened to an order by now: paid (customers paying in advance), shipped, cancelled, and its invoice.
     *
     * @param CustomerData                    $customer
     * @param list<array{string, int, float}> $items    SKU, quantity, unit price
     *
     * @return array<string, mixed>
     */
    private function plan(int $number, array $customer, \DateTimeImmutable $date, array $items, ?OrderStatus $status = null, ?\DateTimeImmutable $shipped = null): array
    {
        $total = 0.0;
        $heavy = false;
        foreach ($items as [$sku, $quantity, $price]) {
            $total += $quantity * $price;
            $heavy = $heavy || $this->products[$sku]['price'] > 1000;
        }

        $method = $heavy && $customer['business']
            ? ShippingMethod::Freight
            : ShippingMethod::from($this->pick(['standard' => 62, 'express' => 14, 'pickup' => 12, 'freight' => 12]));

        // customers paying in advance take up to five days to pay; companies often want the goods on a later day,
        // when their building site is ready for them
        $paidAt    = $customer['prepay'] ? $date->modify(\sprintf('+%d minutes', $this->random->getInt(60, 5 * 24 * 60))) : null;
        $shippedAt = $this->workingTime(($paidAt ?? $date)->modify(\sprintf('+%d minutes', $customer['business'] && 1 === $this->random->getInt(1, 3)
            ? $this->random->getInt(3 * 24 * 60, 12 * 24 * 60)
            : $this->random->getInt(2 * 60, 2 * 24 * 60))), $paidAt ?? $date);
        $cancelled = null === $status && 1 === $this->random->getInt(1, 18);
        // a given shipping time replaces the drawn one; the draws stay, so the other orders do not change
        $shippedAt = $shipped ?? $shippedAt;

        if (null === $status) {
            $status = match (true) {
                $cancelled                                => OrderStatus::Cancelled,
                $shippedAt <= $this->now                  => OrderStatus::Shipped,
                null !== $paidAt && $paidAt <= $this->now => OrderStatus::Paid,
                default                                   => OrderStatus::Pending,
            };
        }
        if (OrderStatus::Shipped === $status && $shippedAt > $this->now) {
            $shippedAt = $this->now->modify('-5 minutes');
        }
        if (OrderStatus::Paid === $status) {
            $paidAt = $date->modify('+40 minutes');
        }

        $address = null;
        if ($customer['business'] && 1 === $this->random->getInt(1, 3)) {
            // a construction site of the customer
            $streets = DemoData::STREETS;
            $street  = $streets[$this->random->getInt(0, \count($streets) - 1)];
            $address = [
                'recipient'  => $customer['name'] . ', Site ' . $street,
                'street'     => $street . ' ' . $this->random->getInt(1, 90),
                'postalCode' => $customer['postalCode'],
                'city'       => $customer['city'],
            ];
        }

        return [
            'number'    => $number,
            'customer'  => $customer,
            'date'      => $date,
            'items'     => $items,
            'total'     => $total,
            'status'    => $status,
            'method'    => $method,
            'shippedAt' => OrderStatus::Shipped === $status ? $shippedAt : null,
            'tracking'  => OrderStatus::Shipped === $status && $method->hasTracking()
                ? \sprintf('99.00.%06d.%05d', $this->random->getInt(100000, 999999), $this->random->getInt(10000, 99999))
                : null,
            'reference' => $customer['business'] && $this->random->getInt(1, 10) <= 6
                ? \sprintf('PO-%s-%04d', $date->format('Y'), $this->random->getInt(1000, 9999))
                : null,
            'note'    => 1 === $this->random->getInt(1, 12) ? DemoData::NOTES[$this->random->getInt(0, \count(DemoData::NOTES) - 1)] : null,
            'address' => $address,
            'invoice' => $this->invoicePlan($customer, $status, $date, $paidAt, $shippedAt, $total),
        ];
    }

    /**
     * Customers who pay in advance get the invoice with the order and pay it before the shipment; the others get it
     * with the goods and pay within their terms, some of them late.
     *
     * @param CustomerData $customer
     *
     * @return array<string, mixed>|null
     */
    private function invoicePlan(array $customer, OrderStatus $status, \DateTimeImmutable $date, ?\DateTimeImmutable $paidAt, \DateTimeImmutable $shippedAt, float $total): ?array
    {
        if (!\in_array($status, [OrderStatus::Paid, OrderStatus::Shipped], true)) {
            return null;
        }

        $today = $this->now->setTime(0, 0);
        if ($customer['prepay']) {
            $issuedAt = $date->setTime(0, 0);

            return [
                'issuedAt' => $issuedAt,
                'dueAt'    => $issuedAt->modify('+10 days'),
                'paidAt'   => ($paidAt ?? $date)->setTime(0, 0),
                'amount'   => $total,
            ];
        }

        $issuedAt = $shippedAt->setTime(0, 0);
        $terms    = $this->customerTerms($customer);
        $delay    = 1 === $this->random->getInt(1, 9) ? $terms + $this->random->getInt(10, 45) : $this->random->getInt(5, $terms + 5);
        $paidOn   = $issuedAt->modify(\sprintf('+%d days', $delay));

        return [
            'issuedAt' => $issuedAt,
            'dueAt'    => $issuedAt->modify(\sprintf('+%d days', $terms)),
            'paidAt'   => $paidOn <= $today ? $paidOn : null,
            'amount'   => $total,
        ];
    }

    /**
     * @param CustomerData $customer
     */
    private function customerTerms(array $customer): int
    {
        return $customer['business'] && $customer['terms'] > 0 ? $customer['terms'] : 10;
    }

    /**
     * Invoice numbers count up per year in the order of the invoice dates.
     *
     * @param list<array<string, mixed>> $plans
     */
    private function numberInvoices(array &$plans): void
    {
        $invoices = [];
        foreach ($plans as $index => $plan) {
            if (\is_array($plan['invoice'])) {
                $invoices[] = [$plan['invoice']['issuedAt'], $plan['number'], $index];
            }
        }
        sort($invoices);

        $sequences = [];
        foreach ($invoices as [$issuedAt, , $index]) {
            \assert($issuedAt instanceof \DateTimeImmutable);
            $year                               = $issuedAt->format('Y');
            $sequences[$year]                   = ($sequences[$year] ?? 0) + 1;
            $plans[$index]['invoice']['number'] = \sprintf('INV-%s-%05d', $year, $sequences[$year]);
        }
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function persist(EntityManagerInterface $manager, array $plan): void
    {
        $customer = $plan['customer'];
        $order    = new Order();
        $order->setNumber($plan['number']);
        $order->setCustomer($manager->getReference(Customer::class, $customer['id']));
        // to the minute, as the form edits them: otherwise the first save of an order would change its times
        $order->setOrderDate($this->toMinute($plan['date']));
        $order->setStatus($plan['status']);
        $order->setShippingMethod($plan['method']);
        $order->setShippedAt(null === $plan['shippedAt'] ? null : $this->toMinute($plan['shippedAt']));
        $order->setTrackingNumber($plan['tracking']);
        $order->setReference($plan['reference']);
        $order->setInternalNote($plan['note']);

        foreach ($plan['items'] as [$sku, $quantity, $price]) {
            $item = new OrderItem();
            $item->setProduct($manager->getReference(Product::class, $this->products[$sku]['id']));
            $item->setQuantity($quantity);
            $item->setUnitPrice($price);
            $order->addItem($item);
        }
        $order->recalculate();

        $address = new Address();
        $address->setRecipient($plan['address']['recipient'] ?? $customer['name']);
        $address->setStreet($plan['address']['street'] ?? $customer['street']);
        $address->setPostalCode($customer['postalCode']);
        $address->setCity($customer['city']);
        $order->setDeliveryAddress($address);
        $manager->persist($order);

        if (\is_array($plan['invoice'])) {
            $invoice = new Invoice();
            $invoice->setNumber($plan['invoice']['number']);
            $invoice->setOrder($order);
            $invoice->setIssuedAt($plan['invoice']['issuedAt']);
            $invoice->setDueAt($plan['invoice']['dueAt']);
            $invoice->setAmount($order->getTotal());
            if (null !== $plan['invoice']['paidAt']) {
                $invoice->markPaid($plan['invoice']['paidAt']);
            }
            else {
                $invoice->setStatus(InvoiceStatus::Open);
            }
            $manager->persist($invoice);
        }
    }

    /**
     * One to four products, the cheap ones more often and in larger quantities; private customers buy no machines for
     * thousands of francs, and products that are no longer sold appear only in older orders.
     *
     * @param CustomerData $customer
     *
     * @return list<array{string, int, float}>
     */
    private function items(array $customer, \DateTimeImmutable $date): array
    {
        $recent  = $date > $this->now->modify('-120 days');
        $weights = [];
        foreach ($this->products as $sku => $product) {
            if (($recent && !$product['active']) || (!$customer['business'] && $product['price'] > 800)) {
                continue;
            }
            $weights[$sku] = $product['weight'];
        }

        $items = [];
        $count = (int) $this->pick(['1' => 35, '2' => 30, '3' => 22, '4' => 13]);
        while (\count($items) < $count) {
            $sku = $this->pickFloat($weights);
            unset($weights[$sku]);
            $price    = $this->products[$sku]['price'];
            $quantity = match (true) {
                $price > 1000 => 1,
                $price > 300  => $this->random->getInt(1, 2),
                $price > 100  => $this->random->getInt(1, 4),
                $price > 30   => $this->random->getInt(1, 8),
                default       => $this->random->getInt(2, 6) * 5,
            };
            // the customer's discount, rounded to 5 centimes as Swiss prices are
            $unitPrice = round($price * (100 - $customer['discount']) / 100 * 20) / 20;
            $items[]   = [$sku, $quantity, $unitPrice];
        }

        return $items;
    }

    /**
     * A customer who existed at the given date, the regular ones more often.
     *
     * @return CustomerData
     */
    private function customerAt(\DateTimeImmutable $date): array
    {
        $weights = [];
        foreach ($this->customers as $id => $customer) {
            if ($customer['since'] <= $date) {
                $weights[$id] = $customer['weight'];
            }
        }

        return $this->customers[(int) $this->pickFloat($weights)];
    }

    private function toMinute(\DateTimeImmutable $time): \DateTimeImmutable
    {
        return $time->setTime((int) $time->format('G'), (int) $time->format('i'));
    }

    /**
     * The time of an order: on a working day (sometimes a Saturday morning) between 7:00 and 18:00.
     */
    private function officeHours(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $weekday = (int) $date->format('N');
        if (7 === $weekday || (6 === $weekday && $this->random->getInt(1, 5) > 1)) {
            $date = $date->modify('next monday');
        }

        return $date->setTime($this->random->getInt(7, 17), $this->random->getInt(0, 59), $this->random->getInt(0, 59));
    }

    /**
     * The warehouse ships on working days between 8:00 and 17:00: the next such time from the given one on, and never
     * before the given earliest time.
     */
    private function workingTime(\DateTimeImmutable $date, \DateTimeImmutable $earliest): \DateTimeImmutable
    {
        $hour = (int) $date->format('G');
        if ($hour >= 17) {
            $date = $date->modify('+1 day');
            $hour = 0;
        }
        while ((int) $date->format('N') >= 6) {
            $date = $date->modify('+1 day');
            $hour = 0;
        }
        $time = $date->setTime($hour >= 8 ? $hour : $this->random->getInt(8, 16), $this->random->getInt(0, 59));

        return $time < $earliest ? $earliest->modify('+30 minutes') : $time;
    }

    private function readCustomers(EntityManagerInterface $manager): void
    {
        foreach ($manager->getRepository(Customer::class)->findAll() as $customer) {
            $id       = (int) $customer->getId();
            $business = CustomerType::Business === $customer->getType();
            // a few large customers order most, as in real life; those of the screenshots are among them
            $regularity           = isset(DemoData::FEATURED_CUSTOMERS[$customer->getName()]) ? 0.95 : $this->random->getFloat(0, 1);
            $this->customers[$id] = [
                'id'         => $id,
                'business'   => $business,
                'prepay'     => 0 === $customer->getPaymentTerms(),
                'terms'      => $customer->getPaymentTerms(),
                'discount'   => $customer->getDiscount(),
                'since'      => $customer->getCreatedAt(),
                'name'       => $customer->getName(),
                'street'     => $customer->getStreet(),
                'postalCode' => $customer->getPostalCode(),
                'city'       => $customer->getCity(),
                'weight'     => ($business ? 1.0 : 0.25) * (0.15 + $regularity ** 3 * 4),
            ];
        }
        $manager->clear();
    }

    private function readProducts(EntityManagerInterface $manager): void
    {
        foreach ($manager->getRepository(Product::class)->findAll() as $product) {
            $price                              = (float) $product->getPrice();
            $this->products[$product->getSku()] = [
                'id'     => (int) $product->getId(),
                'price'  => $price,
                'active' => $product->isActive(),
                // consumables are ordered far more often than machines
                'weight' => 1 / sqrt($price),
            ];
        }
        $manager->clear();
    }

    /**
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

    /**
     * @param array<array-key, float> $weights
     */
    private function pickFloat(array $weights): string
    {
        $roll = $this->random->getFloat(0, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_last($weights);
    }
}
