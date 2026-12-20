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

use Symfony\Component\Validator\Constraints as Assert;

final class PluginInput
{
    #[Assert\NotNull]
    #[Assert\Choice(choices: ['active', 'inactive', 'uninstalled'])]
    public ?string $state = null;
}
