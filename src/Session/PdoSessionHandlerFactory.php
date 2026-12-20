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

namespace App\Session;

use Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler;

class PdoSessionHandlerFactory
{
    public static function create(string $databaseUrl, string $prefix): PdoSessionHandler
    {
        $options = ['db_table' => $prefix . 'sessions'];

        // The transactional lock is a BEGIN IMMEDIATE held until the end of the request, on a connection of its own:
        // SQLite locks the whole file, so every write of Doctrine during the request would wait for it, then fail.
        if (preg_match('/^[\w+-]*sqlite\w*:/i', $databaseUrl) === 1) {
            $options['lock_mode'] = PdoSessionHandler::LOCK_NONE;
        }

        return new PdoSessionHandler($databaseUrl, $options);
    }
}
