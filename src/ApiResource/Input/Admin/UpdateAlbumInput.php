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

/**
 * Only the given properties are changed.
 */
final class UpdateAlbumInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    public ?string $description = null;

    #[ApiProperty(description: 'New parent album, 0 to move the album to the gallery root.')]
    #[Assert\PositiveOrZero]
    public ?int $parentId = null;

    #[ApiProperty(description: 'Making an album public makes its parents public; making it private makes its sub-albums private.')]
    #[Assert\Choice(choices: ['public', 'private'])]
    public ?string $status = null;

    #[ApiProperty(description: 'Unlocking an album unlocks its parents; locking it locks its sub-albums.')]
    public ?bool $visible = null;

    public ?bool $commentable = null;

    #[ApiProperty(description: 'Representative image, which does not have to belong to the album; 0 to pick one of its images at random.')]
    #[Assert\PositiveOrZero]
    public ?int $representativeImageId = null;
}
