<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The staff of the demo, each with the password "demo" (README.md lists them).
 */
final class UserFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (DemoData::USERS as $username => [$fullName, $roles, $pilot, $enabled]) {
            $user = new User();
            $user->setUsername($username);
            $user->setFullName($fullName);
            $user->setEmail(\sprintf('%s@example.com', strtolower(str_replace(' ', '.', $fullName))));
            $user->setAssignedRoles($roles);
            $user->setPilot($pilot);
            $user->setEnabled($enabled);
            $user->setPassword($this->passwordHasher->hashPassword($user, DemoData::PASSWORD));
            $manager->persist($user);
        }

        $manager->flush();
    }
}
