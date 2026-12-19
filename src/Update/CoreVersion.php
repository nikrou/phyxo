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

namespace App\Update;

final readonly class CoreVersion
{
    public function __construct(
        public string $version,
        public string $href,
        public ?string $checksum = null,
    ) {
    }

    public function getBranch(): string
    {
        return implode('.', array_slice(explode('.', $this->version), 0, 2));
    }
}
