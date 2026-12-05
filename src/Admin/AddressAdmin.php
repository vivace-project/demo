<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\Address;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Route\RouteCollectionInterface;

/**
 * The delivery address of an order, edited inside the order form as an embedded admin (AdminType).
 *
 * @extends AbstractAdmin<Address>
 */
final class AddressAdmin extends AbstractAdmin
{
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->clear();
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('recipient', null, ['required' => false, 'help' => 'Company or person, e.g. "Site Bahnhofplatz, Hofer Bau AG"'])
            ->add('street', null, ['required' => false])
            ->add('postalCode', null, ['required' => false])
            ->add('city', null, ['required' => false])
            ->add('country', CountryType::class, ['preferred_choices' => ['CH', 'LI', 'DE', 'AT', 'FR', 'IT']]);
    }
}
