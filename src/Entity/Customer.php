<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use App\Enum\CustomerType;
use App\Repository\CustomerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Vivace\AuditBundle\Model\AuditInterface;

/**
 * A company or a private person who orders. Companies have a name, a VAT number, a contact person and buy on
 * invoice; private customers have a first and a last name.
 */
#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\Index(fields: ['createdAt'])]
#[UniqueEntity('number')]
class Customer implements AuditInterface
{
    public const LANGUAGES = ['German' => 'de', 'French' => 'fr', 'Italian' => 'it', 'English' => 'en'];

    public const PAYMENT_TERMS = ['Prepayment' => 0, '10 days' => 10, '30 days' => 30, '60 days' => 60];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** "C-10023"; given by CustomerAdmin when a customer is created. */
    #[ORM\Column(length: 20, unique: true)]
    private string $number = '';

    #[ORM\Column(length: 20, enumType: CustomerType::class)]
    private CustomerType $type = CustomerType::Business;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $companyName = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Regex('/^CHE-\d{3}\.\d{3}\.\d{3} (MWST|TVA|IVA)$/', message: 'A Swiss VAT number looks like "CHE-123.456.789 MWST".')]
    private ?string $vatNumber = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $contactPerson = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $lastName = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private string $street = '';

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    private string $postalCode = '';

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    private string $city = '';

    #[ORM\Column(length: 2)]
    #[Assert\Country]
    private string $country = 'CH';

    #[ORM\Column(length: 2)]
    #[Assert\Choice(choices: self::LANGUAGES)]
    private string $language = 'de';

    /** Discount on the list prices, in percent. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(min: 0, max: 30)]
    private int $discount = 0;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $creditLimit = null;

    /** Days until an invoice is due; 0 means the customer pays in advance. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Choice(choices: self::PAYMENT_TERMS)]
    private int $paymentTerms = 30;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $accountManager = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Order> */
    #[ORM\OneToMany(targetEntity: Order::class, mappedBy: 'customer')]
    #[ORM\OrderBy(['orderDate' => \SortDirection::Descending])]
    private Collection $orders;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->orders    = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getName();
    }

    /**
     * Companies need a name, private customers a first and a last name. Validated as a whole, because the form shows
     * the fields of one type only (ChoiceFieldMaskType).
     */
    #[Assert\Callback]
    public function validateName(ExecutionContextInterface $context): void
    {
        if (CustomerType::Business === $this->type && null === $this->companyName) {
            $context->buildViolation('A company needs a name.')->atPath('companyName')->addViolation();
        }
        if (CustomerType::Private === $this->type) {
            foreach (['firstName' => $this->firstName, 'lastName' => $this->lastName] as $path => $value) {
                if (null === $value) {
                    $context->buildViolation('This value should not be blank.')->atPath($path)->addViolation();
                }
            }
        }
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

    public function getType(): CustomerType
    {
        return $this->type;
    }

    public function setType(CustomerType $type): void
    {
        $this->type = $type;
    }

    public function isBusiness(): bool
    {
        return CustomerType::Business === $this->type;
    }

    /**
     * The company name, or the full name of a private customer.
     */
    public function getName(): string
    {
        if (CustomerType::Business === $this->type) {
            return (string) $this->companyName;
        }

        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function getCompanyName(): ?string
    {
        return $this->companyName;
    }

    public function setCompanyName(?string $companyName): void
    {
        $this->companyName = $companyName;
    }

    public function getVatNumber(): ?string
    {
        return $this->vatNumber;
    }

    public function setVatNumber(?string $vatNumber): void
    {
        $this->vatNumber = $vatNumber;
    }

    public function getContactPerson(): ?string
    {
        return $this->contactPerson;
    }

    public function setContactPerson(?string $contactPerson): void
    {
        $this->contactPerson = $contactPerson;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = (string) $email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function getStreet(): string
    {
        return $this->street;
    }

    public function setStreet(?string $street): void
    {
        $this->street = (string) $street;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): void
    {
        $this->postalCode = (string) $postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(?string $city): void
    {
        $this->city = (string) $city;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function setCountry(?string $country): void
    {
        $this->country = (string) $country;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): void
    {
        $this->language = (string) $language;
    }

    public function getDiscount(): int
    {
        return $this->discount;
    }

    public function setDiscount(?int $discount): void
    {
        $this->discount = (int) $discount;
    }

    public function getCreditLimit(): ?string
    {
        // SQLite returns decimals without their trailing zeros
        return null === $this->creditLimit ? null : number_format((float) $this->creditLimit, 2, '.', '');
    }

    public function setCreditLimit(string|float|null $creditLimit): void
    {
        $this->creditLimit = null === $creditLimit ? null : number_format((float) $creditLimit, 2, '.', '');
    }

    public function getPaymentTerms(): int
    {
        return $this->paymentTerms;
    }

    public function setPaymentTerms(?int $paymentTerms): void
    {
        $this->paymentTerms = (int) $paymentTerms;
    }

    public function getAccountManager(): ?User
    {
        return $this->accountManager;
    }

    public function setAccountManager(?User $accountManager): void
    {
        $this->accountManager = $accountManager;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    /**
     * @return Collection<int, Order>
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }
}
