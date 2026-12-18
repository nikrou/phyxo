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

namespace App\Enum;

/**
 * Extensions that are services of the container, and can have settings stored in the configuration parameter
 * "<type>_<id>".
 */
enum ExtensionType: string
{
    case THEME = 'theme';
    case PLUGIN = 'plugin';
}
