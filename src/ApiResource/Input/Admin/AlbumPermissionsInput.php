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

namespace App\ApiResource\Input\Admin;

use ApiPlatform\Metadata\ApiProperty;
use Symfony\Component\Validator\Constraints as Assert;

final class AlbumPermissionsInput
{
    /** @var list<int> */
    #[Assert\All([new Assert\Positive()])]
    public array $userIds = [];

    /** @var list<int> */
    #[Assert\All([new Assert\Positive()])]
    public array $groupIds = [];

    #[ApiProperty(description: 'Also allows the users and groups on the private sub-albums.')]
    public bool $applyToSubAlbums = false;
}
