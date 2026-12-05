<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

foreach (glob(dirname(__DIR__) . '/var/cache/prod/*.preload.php') ?: [] as $file) {
    require $file;
}
