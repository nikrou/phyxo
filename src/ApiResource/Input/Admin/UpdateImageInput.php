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
use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Only the given properties are changed.
 */
final class UpdateImageInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    public ?string $description = null;

    #[Assert\Length(max: 255)]
    public ?string $author = null;

    public ?DateTimeImmutable $dateCreation = null;

    #[ApiProperty(description: 'Privacy level: 0 everybody, 1 contacts, 2 friends, 4 family, 8 administrators.')]
    #[Assert\Choice(choices: [0, 1, 2, 4, 8])]
    public ?int $level = null;

    /** @var list<int>|null */
    #[ApiProperty(description: 'Albums of the image, replacing the current ones.')]
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Positive()])]
    public ?array $albumIds = null;

    /** @var list<int>|null */
    #[ApiProperty(description: 'Tags of the image, replacing the current ones.')]
    #[Assert\All([new Assert\Positive()])]
    public ?array $tagIds = null;
}
