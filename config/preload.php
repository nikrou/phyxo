<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

foreach (glob(dirname(__DIR__).'/var/cache/prod/*/main/*.preload.php') ?: [] as $file) {
    require $file;
}
