<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Enum\ShippingMethod;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vivace\AuditBundle\Model\AuditInterface;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
// "order" is a reserved word in SQL
#[ORM\Table(name: 'sales_order')]
#[ORM\Index(fields: ['orderDate'])]
#[ORM\Index(fields: ['status'])]
#[UniqueEntity('number')]
class Order implements AuditInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Shown as "#10482"; given by OrderAdmin when an order is created. */
    #[ORM\Column(unique: true)]
    private int $number = 0;

    #[ORM\ManyToOne(inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Customer $customer = null;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Pending;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $orderDate;

    /** The customer's own reference, e.g. the number of their purchase order. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $reference = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'An order needs at least one item.')]
    private Collection $items;

    /** The sum of the items in CHF, kept in a column so that lists can sort and filter by it. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $total = '0.00';

    #[ORM\Column(length: 20, enumType: ShippingMethod::class)]
    private ShippingMethod $shippingMethod = ShippingMethod::Standard;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $trackingNumber = null;

    #[ORM\OneToOne(cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Assert\Valid]
    private ?Address $deliveryAddress = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $internalNote = null;

    #[ORM\OneToOne(mappedBy: 'order')]
    private ?Invoice $invoice = null;

    public function __construct()
    {
        $this->items     = new ArrayCollection();
        $this->orderDate = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return 0 === $this->number ? '' : '#' . $this->number;
    }

    /**
     * A shipped order has a shipping date; a cancelled one cannot have been shipped.
     */
    #[Assert\Callback]
    public function validateShipment(ExecutionContextInterface $context): void
    {
        if (OrderStatus::Shipped === $this->status && null === $this->shippedAt) {
            $context->buildViolation('A shipped order needs the date of the shipment.')->atPath('shippedAt')->addViolation();
        }
        if (OrderStatus::Cancelled === $this->status && null !== $this->shippedAt) {
            $context->buildViolation('A shipped order cannot be cancelled.')->atPath('status')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function setNumber(int $number): void
    {
        $this->number = $number;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): void
    {
        $this->customer = $customer;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function setStatus(OrderStatus $status): void
    {
        $this->status = $status;
    }

    public function getOrderDate(): ?\DateTimeImmutable
    {
        return $this->orderDate;
    }

    public function setOrderDate(?\DateTimeImmutable $orderDate): void
    {
        $this->orderDate = $orderDate;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): void
    {
        $this->reference = $reference;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(OrderItem $item): void
    {
        if (!$this->items->contains($item)) {
            $item->setOrder($this);
            $this->items->add($item);
        }
    }

    public function removeItem(OrderItem $item): void
    {
        $this->items->removeElement($item);
    }

    /**
     * Numbers the items in their order and sums them up; OrderAdmin calls it before saving.
     */
    public function recalculate(): void
    {
        $cents    = 0;
        $position = 0;
        foreach ($this->items as $item) {
            $item->setPosition(++$position);
            $cents += $item->getLineTotalInCents();
        }
        $this->total = number_format($cents / 100, 2, '.', '');
    }

    public function getTotal(): string
    {
        // SQLite returns decimals without their trailing zeros
        return number_format((float) $this->total, 2, '.', '');
    }

    public function getItemCount(): int
    {
        return $this->items->count();
    }

    public function getShippingMethod(): ShippingMethod
    {
        return $this->shippingMethod;
    }

    public function setShippingMethod(ShippingMethod $shippingMethod): void
    {
        $this->shippingMethod = $shippingMethod;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function setShippedAt(?\DateTimeImmutable $shippedAt): void
    {
        $this->shippedAt = $shippedAt;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function setTrackingNumber(?string $trackingNumber): void
    {
        $this->trackingNumber = $trackingNumber;
    }

    public function getDeliveryAddress(): ?Address
    {
        return $this->deliveryAddress;
    }

    public function setDeliveryAddress(?Address $deliveryAddress): void
    {
        $this->deliveryAddress = $deliveryAddress;
    }

    public function getInternalNote(): ?string
    {
        return $this->internalNote;
    }

    public function setInternalNote(?string $internalNote): void
    {
        $this->internalNote = $internalNote;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): void
    {
        $this->invoice = $invoice;
    }

    /**
     * Marks a paid order as shipped, as the batch action "Mark as shipped" does.
     */
    public function ship(\DateTimeImmutable $at, ?string $trackingNumber = null): void
    {
        $this->status    = OrderStatus::Shipped;
        $this->shippedAt = $at;
        $this->trackingNumber ??= $trackingNumber;
    }
}
