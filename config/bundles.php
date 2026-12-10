<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class        => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class         => ['all' => true],
    Doctrine\Bundle\FixturesBundle\DoctrineFixturesBundle::class => ['all' => true],
    Symfony\Bundle\MonologBundle\MonologBundle::class            => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class          => ['all' => true],
    Symfony\UX\StimulusBundle\StimulusBundle::class              => ['all' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class                  => ['all' => true],
    Twig\Extra\TwigExtraBundle\TwigExtraBundle::class            => ['all' => true],
    Knp\Bundle\MenuBundle\KnpMenuBundle::class                   => ['all' => true],
    Vivace\Twig\Bridge\Symfony\VivaceTwigBundle::class           => ['all' => true],
    Vivace\Form\Bridge\Symfony\VivaceFormBundle::class           => ['all' => true],
    Vivace\BlockBundle\VivaceBlockBundle::class                  => ['all' => true],
    Vivace\Exporter\Bridge\Symfony\VivaceExporterBundle::class   => ['all' => true],
    Vivace\AdminBundle\VivaceAdminBundle::class                  => ['all' => true],
    Vivace\AdminORMBundle\VivaceAdminORMBundle::class            => ['all' => true],
    Vivace\AdminlteThemeBundle\VivaceAdminlteThemeBundle::class  => ['all' => true],
    Vivace\AdminLockBundle\VivaceAdminLockBundle::class          => ['all' => true],
    Vivace\AuditBundle\VivaceAuditBundle::class                  => ['all' => true],
    Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class      => ['all' => true],
    Vich\UploaderBundle\VichUploaderBundle::class                => ['all' => true],
    Symfony\Bundle\DebugBundle\DebugBundle::class                => ['dev' => true],
    Symfony\Bundle\WebProfilerBundle\WebProfilerBundle::class    => ['dev' => true, 'test' => true],
];
