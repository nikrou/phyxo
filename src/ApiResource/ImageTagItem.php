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

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;

final readonly class ImageTagItem
{
    public function __construct(
        #[ApiProperty(description: 'Null for a tag that does not exist yet: it is created when an administrator validates it.')]
        public ?int $id,
        public string $name,
        #[ApiProperty(description: 'add or delete while the change the current user asked for waits for an administrator, null otherwise.')]
        public ?string $pending,
    ) {
    }
}
