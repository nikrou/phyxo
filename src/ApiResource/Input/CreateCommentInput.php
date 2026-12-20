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

final class CreateCommentInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 10000)]
    public string $content = '';

    #[ApiProperty(description: 'Name displayed for the comment. Only used for guests: authenticated users comment under their username.')]
    #[Assert\Length(max: 255)]
    public ?string $author = null;

    #[ApiProperty(description: 'Only used for guests, never displayed. Authenticated users default to their own address.')]
    #[Assert\Email]
    #[Assert\Length(max: 255)]
    public ?string $email = null;

    #[Assert\Length(max: 255)]
    public ?string $websiteUrl = null;
}
