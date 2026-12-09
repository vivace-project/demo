<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Command;

use App\Entity\Address;
use App\Entity\Category;
use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Loader\SymfonyFixturesLoader;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Puts the demo back to its start: the database schema anew, the demo data loaded, the uploaded pictures of the
 * products removed, the record locks of the admin released (they name records by their ids, which start again). For
 * development, and for a public demo every night.
 */
#[AsCommand(name: 'app:demo:reset', description: 'Recreates the database schema and loads the demo data')]
final class DemoResetCommand extends Command
{
    private const COUNTED = [
        'Users'              => User::class,
        'Categories'         => Category::class,
        'Products'           => Product::class,
        'Customers'          => Customer::class,
        'Orders'             => Order::class,
        'Order items'        => OrderItem::class,
        'Delivery addresses' => Address::class,
        'Invoices'           => Invoice::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'doctrine.fixtures.loader')]
        private readonly SymfonyFixturesLoader $fixturesLoader,
        #[Autowire(service: 'app.locks')]
        private readonly CacheItemPoolInterface $locks,
        #[Autowire(param: 'app.uploads_directory')]
        private readonly string $uploadsDirectory,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$io->confirm('This deletes all data of the demo and loads it anew. Continue?')) {
            return Command::SUCCESS;
        }

        $start = hrtime(true);

        $io->text('Recreating the database schema');
        $schemaTool = new SchemaTool($this->entityManager);
        $metadata   = $this->entityManager->getMetadataFactory()->getAllMetadata();
        // SQLite checks the foreign keys (config/services.yaml) also while it drops tables, and unlike other databases
        // it cannot drop the keys first: they are off while the tables go
        $connection = $this->entityManager->getConnection();
        $sqlite     = $connection->getDatabasePlatform() instanceof SQLitePlatform;
        if ($sqlite) {
            $connection->executeStatement('PRAGMA foreign_keys = OFF');
        }
        $schemaTool->dropDatabase();
        if ($sqlite) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }
        $schemaTool->createSchema($metadata);

        $io->text('Loading the demo data');
        // appended to the empty schema: there is nothing to purge
        (new ORMExecutor($this->entityManager))->execute($this->fixturesLoader->getFixtures(), true);

        // the new products have no pictures, and the files of the old ones belong to nobody
        $io->text('Removing the uploaded pictures');
        (new Filesystem())->remove($this->uploadsDirectory);

        $io->text('Releasing the record locks');
        $this->locks->clear();

        $rows = [];
        foreach (self::COUNTED as $label => $class) {
            $rows[] = [$label, $this->entityManager->getRepository($class)->count()];
        }
        $io->table(['Records', 'Count'], $rows);

        $io->success(\sprintf(
            'The demo is ready (%.1f s). Log in as anna, marco, sophie, petra or lukas with the password "demo".',
            (hrtime(true) - $start) / 1e9,
        ));

        return Command::SUCCESS;
    }
}
