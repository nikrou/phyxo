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

enum AlbumImageDeletionMode: string
{
    /** Images are kept, even if they no longer belong to any album. */
    case NO_DELETE = 'no_delete';

    /** Images that belong to no other album are deleted. */
    case DELETE_ORPHANS = 'delete_orphans';

    /** All images of the albums are deleted, even those also in other albums. */
    case FORCE_DELETE = 'force_delete';
}
