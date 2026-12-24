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

namespace App\ApiResource\Input;

use ApiPlatform\Metadata\ApiProperty;
use Symfony\Component\Validator\Constraints as Assert;

final class SetImageTagsInput
{
    /**
     * @var list<int>
     */
    #[ApiProperty(description: 'Ids of the existing tags the image keeps or gets.')]
    #[Assert\All([new Assert\Type('integer'), new Assert\Positive()])]
    public array $tagIds = [];

    /**
     * @var list<string>
     */
    #[ApiProperty(description: 'Names of tags the image gets or keeps waiting for; a tag is created when none has that name.')]
    #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 255)])]
    public array $newTags = [];
}
