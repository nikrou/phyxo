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
use App\Enum\ExtensionCategory;
use Symfony\Component\Validator\Constraints as Assert;

final class ExtensionUpdateInput
{
    #[ApiProperty(description: 'plugins, themes or languages.')]
    #[Assert\NotBlank]
    #[Assert\Choice(callback: [self::class, 'types'])]
    public string $type = '';

    #[ApiProperty(description: 'Id of the extension: name of its directory, or language code.')]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z0-9_-]+$/')]
    public string $extensionId = '';

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_map(static fn (ExtensionCategory $category): string => $category->value, ExtensionCategory::cases());
    }
}
