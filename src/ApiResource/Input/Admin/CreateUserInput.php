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

final class CreateUserInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 100)]
    public string $username = '';

    #[ApiProperty(description: 'Without password, the user can only log in after resetting it.')]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Length(max: 4096)]
    public ?string $password = null;

    #[Assert\Email]
    #[Assert\Length(max: 255)]
    public ?string $email = null;

    #[ApiProperty(description: 'normal, admin or webmaster; only webmasters can create administrators and webmasters.')]
    #[Assert\Choice(choices: ['normal', 'admin', 'webmaster'])]
    public string $status = 'normal';
}
