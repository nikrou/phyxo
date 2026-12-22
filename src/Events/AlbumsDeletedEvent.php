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

namespace App\Events;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after albums were deleted, with their sub-albums, so that a plugin can delete what it stores about them.
 */
class AlbumsDeletedEvent extends Event
{
    /**
     * @param list<int> $albumIds
     */
    public function __construct(private readonly array $albumIds)
    {
    }

    /**
     * @return list<int>
     */
    public function getAlbumIds(): array
    {
        return $this->albumIds;
    }
}
