<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;
use Vivace\AuditBundle\Attribute\AuditIgnore;
use Vivace\AuditBundle\Model\AuditInterface;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[UniqueEntity('sku')]
#[Vich\Uploadable]
class Product implements AuditInterface
{
    public const UNITS = ['Piece' => 'pc', 'Set' => 'set', 'Box' => 'box', 'Bag' => 'bag', 'Pair' => 'pair', 'Roll' => 'roll'];

    /** Below this stock the product is reordered; the list marks it. */
    public const LOW_STOCK = 10;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^SKU-\d{4}$/', message: 'An SKU looks like "SKU-0907".')]
    private string $sku = '';

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\ManyToOne(inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Category $category = null;

    /** List price in CHF, without VAT. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private string $price = '0.00';

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: self::UNITS)]
    private string $unit = 'pc';

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $stock = 0;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /**
     * An uploaded picture (feature flag product_picture_upload, config/packages/vich_uploader.yaml); without one, the
     * demo draws a picture (App\Service\ProductImage). Only images that are what their extension says: Vich names the
     * file by its content.
     */
    #[Vich\UploadableField(mapping: 'product_picture', fileNameProperty: 'pictureName')]
    #[Assert\Image(maxSize: '2M', extensions: ['jpg', 'jpeg', 'png', 'webp'], maxWidth: 4000, maxHeight: 4000, detectCorrupted: true)]
    private ?File $pictureFile = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $pictureName = null;

    /**
     * Changes with every new picture: the file itself is no column, and without a changed column Doctrine would not
     * save the product, so Vich would not store the file.
     */
    #[ORM\Column(nullable: true)]
    #[AuditIgnore]
    private ?\DateTimeImmutable $pictureUpdatedAt = null;

    /**
     * Products a salesperson offers with this one (the battery for the drill).
     *
     * @var Collection<int, Product>
     */
    #[ORM\ManyToMany(targetEntity: self::class)]
    #[ORM\JoinTable(name: 'product_accessory')]
    #[ORM\InverseJoinColumn(name: 'accessory_id')]
    #[ORM\OrderBy(['sku' => \SortDirection::Ascending])]
    private Collection $accessories;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->accessories = new ArrayCollection();
        $this->createdAt   = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return trim($this->sku . ' ' . $this->name);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function setSku(?string $sku): void
    {
        $this->sku = (string) $sku;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = (string) $name;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): void
    {
        $this->category = $category;
    }

    public function getPrice(): string
    {
        // SQLite returns decimals without their trailing zeros
        return number_format((float) $this->price, 2, '.', '');
    }

    public function setPrice(string|float|null $price): void
    {
        $this->price = number_format((float) $price, 2, '.', '');
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function setUnit(?string $unit): void
    {
        $this->unit = (string) $unit;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(?int $stock): void
    {
        $this->stock = (int) $stock;
    }

    public function isLowOnStock(): bool
    {
        return $this->stock < self::LOW_STOCK;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getPictureFile(): ?File
    {
        return $this->pictureFile;
    }

    public function setPictureFile(?File $pictureFile): void
    {
        $this->pictureFile = $pictureFile;
        if (null !== $pictureFile) {
            $this->pictureUpdatedAt = new \DateTimeImmutable();
        }
    }

    public function getPictureName(): ?string
    {
        return $this->pictureName;
    }

    public function setPictureName(?string $pictureName): void
    {
        $this->pictureName = $pictureName;
    }

    public function getPictureUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->pictureUpdatedAt;
    }

    /**
     * @return Collection<int, Product>
     */
    public function getAccessories(): Collection
    {
        return $this->accessories;
    }

    public function addAccessory(Product $accessory): void
    {
        if ($accessory !== $this && !$this->accessories->contains($accessory)) {
            $this->accessories->add($accessory);
        }
    }

    public function removeAccessory(Product $accessory): void
    {
        $this->accessories->removeElement($accessory);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }
}
