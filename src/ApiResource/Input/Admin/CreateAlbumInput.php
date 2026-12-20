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

final class CreateAlbumInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public string $name = '';

    #[ApiProperty(description: 'Parent album; top-level album when omitted.')]
    #[Assert\Positive]
    public ?int $parentId = null;

    public ?string $description = null;

    #[ApiProperty(description: 'Gallery default when omitted. Always private in a private parent.')]
    #[Assert\Choice(choices: ['public', 'private'])]
    public ?string $status = null;

    #[ApiProperty(description: 'Gallery default when omitted. Always locked in a locked parent.')]
    public ?bool $visible = null;

    #[ApiProperty(description: 'Gallery default when omitted.')]
    public ?bool $commentable = null;
}
