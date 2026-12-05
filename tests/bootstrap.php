<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// The demo data, loaded once per run into the database of the test environment (var/data_test.db): the tests read
// it and change only records they look up or create themselves.
$kernel      = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
$application = new Application($kernel);
$application->setAutoExit(false);
$output = new BufferedOutput();
if (0 !== $application->run(new ArrayInput(['command' => 'app:demo:reset', '--no-interaction' => true]), $output)) {
    throw new RuntimeException("The demo data could not be loaded:\n" . $output->fetch());
}
$kernel->shutdown();
