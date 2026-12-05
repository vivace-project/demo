<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Order $order = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Product $product = null;

    #[ORM\Column]
    #[Assert\Positive]
    private int $quantity = 1;

    /** Price per unit in CHF; empty in the form means the product's list price (OrderAdmin fills it in). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\PositiveOrZero]
    private ?string $unitPrice = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    public function __toString(): string
    {
        return \sprintf('%d x %s', $this->quantity, (string) $this->product);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function setOrder(?Order $order): void
    {
        $this->order = $order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): void
    {
        $this->product = $product;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(?int $quantity): void
    {
        $this->quantity = (int) $quantity;
    }

    public function getUnitPrice(): ?string
    {
        // SQLite returns decimals without their trailing zeros
        return null === $this->unitPrice ? null : number_format((float) $this->unitPrice, 2, '.', '');
    }

    public function setUnitPrice(string|float|null $unitPrice): void
    {
        $this->unitPrice = null === $unitPrice ? null : number_format((float) $unitPrice, 2, '.', '');
    }

    /**
     * An item without a price gets the list price of its product.
     */
    public function applyListPrice(): void
    {
        if (null === $this->unitPrice && null !== $this->product) {
            $this->unitPrice = $this->product->getPrice();
        }
    }

    public function getLineTotalInCents(): int
    {
        return (int) round((float) $this->unitPrice * 100) * $this->quantity;
    }

    public function getLineTotal(): string
    {
        return number_format($this->getLineTotalInCents() / 100, 2, '.', '');
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(?int $position): void
    {
        $this->position = (int) $position;
    }
}
