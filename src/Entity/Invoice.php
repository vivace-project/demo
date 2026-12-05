<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use App\Enum\InvoiceStatus;
use App\Repository\InvoiceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ORM\Index(fields: ['dueAt'])]
#[UniqueEntity('number')]
#[UniqueEntity('order', message: 'This order already has an invoice.')]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** "INV-2026-01187"; given by InvoiceAdmin when an invoice is created. */
    #[ORM\Column(length: 20, unique: true)]
    private string $number = '';

    #[ORM\OneToOne(inversedBy: 'invoice')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Order $order = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $issuedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(propertyPath: 'issuedAt', message: 'The due date cannot be before the date of the invoice.')]
    private ?\DateTimeImmutable $dueAt;

    /** In CHF; the order's total when the invoice is created. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $amount = '0.00';

    #[ORM\Column(length: 20, enumType: InvoiceStatus::class)]
    private InvoiceStatus $status = InvoiceStatus::Open;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function __construct()
    {
        $this->issuedAt = new \DateTimeImmutable('today');
        $this->dueAt    = new \DateTimeImmutable('today +30 days');
    }

    public function __toString(): string
    {
        return $this->number;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function setNumber(string $number): void
    {
        $this->number = $number;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function setOrder(?Order $order): void
    {
        $this->order = $order;
        $order?->setInvoice($this);
    }

    public function getCustomer(): ?Customer
    {
        return $this->order?->getCustomer();
    }

    public function getIssuedAt(): ?\DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function setIssuedAt(?\DateTimeImmutable $issuedAt): void
    {
        $this->issuedAt = $issuedAt;
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(?\DateTimeImmutable $dueAt): void
    {
        $this->dueAt = $dueAt;
    }

    public function getAmount(): string
    {
        // SQLite returns decimals without their trailing zeros
        return number_format((float) $this->amount, 2, '.', '');
    }

    public function setAmount(string|float|null $amount): void
    {
        $this->amount = number_format((float) $amount, 2, '.', '');
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    public function setStatus(InvoiceStatus $status): void
    {
        $this->status = $status;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): void
    {
        $this->paidAt = $paidAt;
    }

    public function isPaid(): bool
    {
        return InvoiceStatus::Paid === $this->status;
    }

    public function isOverdue(?\DateTimeImmutable $today = null): bool
    {
        return InvoiceStatus::Open === $this->status
            && null !== $this->dueAt
            && $this->dueAt < ($today ?? new \DateTimeImmutable('today'));
    }

    public function markPaid(\DateTimeImmutable $on): void
    {
        $this->status = InvoiceStatus::Paid;
        $this->paidAt = $on;
    }
}
