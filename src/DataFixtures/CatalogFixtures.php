<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Psr\Clock\ClockInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The catalog: three sections with eight categories and about sixty products, their stock and accessories.
 */
final class CatalogFixtures extends Fixture
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $random = new Randomizer(new Xoshiro256StarStar(hash('sha256', 'vivace-demo-catalog', true)));
        $now    = $this->clock->now();

        /** @var array<string, Category> $categories */
        $categories      = [];
        $sectionPosition = 0;
        foreach (DemoData::CATEGORIES as $sectionName => [$sectionColor, $children]) {
            $section = new Category();
            $section->setName($sectionName);
            $section->setColor($sectionColor);
            $section->setPosition($sectionPosition += 10);
            $manager->persist($section);

            $position = $sectionPosition;
            foreach ($children as $name => $color) {
                $category = new Category();
                $category->setName($name);
                $category->setParent($section);
                $category->setColor($color);
                $category->setPosition(++$position);
                $manager->persist($category);
                $categories[$name] = $category;
            }
        }

        /** @var array<string, Product> $products */
        $products = [];
        foreach (DemoData::PRODUCTS as $sku => [$name, $category, $price, $unit, $description]) {
            $product = new Product();
            $product->setSku($sku);
            $product->setName($name);
            $product->setCategory($categories[$category]);
            $product->setPrice($price);
            $product->setUnit($unit);
            $product->setDescription($description);
            $product->setActive(!\in_array($sku, DemoData::INACTIVE, true));
            // expensive equipment is kept in small numbers, consumables by the pallet
            $stock = (float) $price > 500 ? $random->getInt(12, 40) : ((float) $price > 50 ? $random->getInt(20, 180) : $random->getInt(80, 900));
            $product->setStock(\in_array($sku, DemoData::LOW_STOCK, true) ? $random->getInt(0, Product::LOW_STOCK - 1) : $stock);
            $product->setCreatedAt($now->modify(\sprintf('-%d days', $random->getInt(120, 900)))->setTime($random->getInt(7, 17), $random->getInt(0, 59)));
            $manager->persist($product);
            $products[$sku] = $product;
        }

        foreach (DemoData::ACCESSORIES as $sku => $accessories) {
            foreach ($accessories as $accessory) {
                $products[$sku]->addAccessory($products[$accessory]);
            }
        }

        $manager->flush();
    }
}
