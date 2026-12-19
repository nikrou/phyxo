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

use App\Enum\ExtensionCategory;

final readonly class ExtensionUpdate
{
    public function __construct(
        public ExtensionCategory $category,
        public string $id,
        public string $name,
        public string $currentVersion,
        public ServerRevision $revision,
        public bool $ignored,
    ) {
    }
}
