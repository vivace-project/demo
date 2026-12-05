<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The delivery address of an order: the customer's address, or another one such as a construction site. Edited inside
 * the order's form, as an embedded admin (AddressAdmin); left empty there, OrderAdmin fills in the customer's address.
 */
#[ORM\Entity]
class Address
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $recipient = '';

    #[ORM\Column(length: 120)]
    private string $street = '';

    #[ORM\Column(length: 10)]
    private string $postalCode = '';

    #[ORM\Column(length: 80)]
    private string $city = '';

    #[ORM\Column(length: 2)]
    #[Assert\Country]
    private string $country = 'CH';

    /**
     * An address is either empty or complete.
     */
    #[Assert\Callback]
    public function validateComplete(ExecutionContextInterface $context): void
    {
        if ($this->isEmpty()) {
            return;
        }
        foreach (['recipient' => $this->recipient, 'street' => $this->street, 'postalCode' => $this->postalCode, 'city' => $this->city] as $path => $value) {
            if ('' === trim($value)) {
                $context->buildViolation('This value should not be blank.')->atPath($path)->addViolation();
            }
        }
    }

    public function isEmpty(): bool
    {
        return '' === trim($this->recipient . $this->street . $this->postalCode . $this->city);
    }

    public function __toString(): string
    {
        return \sprintf('%s, %s, %s %s', $this->recipient, $this->street, $this->postalCode, $this->city);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function setRecipient(?string $recipient): void
    {
        $this->recipient = (string) $recipient;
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
}
