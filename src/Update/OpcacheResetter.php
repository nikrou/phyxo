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

namespace App\Update;

final class OpcacheResetter
{
    /**
     * To call after replacing files. Otherwise, for opcache.revalidate_freq seconds (2 by default), the next requests run
     * the scripts compiled before the files were replaced, mixed with the new ones: the redirection following the update
     * falls in that window.
     */
    public static function reset(): void
    {
        if (function_exists('opcache_reset') && in_array(ini_get('opcache.restrict_api'), ['', false], true)) {
            opcache_reset();
        }
    }
}
