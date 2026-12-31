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
final class UpdateUserInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 100)]
    public ?string $username = null;

    #[ApiProperty(description: 'An empty string removes the email address.')]
    #[Assert\Email]
    #[Assert\Length(max: 255)]
    public ?string $email = null;

    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Length(max: 4096)]
    public ?string $password = null;

    #[ApiProperty(description: 'normal, admin or webmaster; only the webmaster can give or take the administrator status. The webmaster status can only be given to an administrator, by the webmaster, who then becomes an administrator. Users cannot change their own status.')]
    #[Assert\Choice(choices: ['normal', 'admin', 'webmaster'])]
    public ?string $status = null;

    #[Assert\Choice(choices: [0, 1, 2, 4, 8])]
    public ?int $level = null;

    /** @var list<int>|null */
    #[ApiProperty(description: 'Replaces the groups of the user.')]
    #[Assert\All([new Assert\Positive()])]
    public ?array $groupIds = null;

    public ?string $language = null;

    public ?string $theme = null;

    #[Assert\Positive]
    public ?int $nbImagePage = null;

    #[Assert\PositiveOrZero]
    public ?int $recentPeriod = null;

    public ?bool $expand = null;

    public ?bool $showNbComments = null;

    public ?bool $showNbHits = null;

    public ?bool $enabledHigh = null;
}
