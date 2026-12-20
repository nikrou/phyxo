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
 * When updating a group, only the given properties are changed.
 */
final class GroupInput
{
    #[ApiProperty(description: 'Required to create a group.')]
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    public ?bool $isDefault = null;

    /** @var list<int>|null */
    #[ApiProperty(description: 'Replaces the members of the group.')]
    #[Assert\All([new Assert\Positive()])]
    public ?array $userIds = null;
}
