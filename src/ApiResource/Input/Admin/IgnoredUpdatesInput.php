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

final class IgnoredUpdatesInput
{
    /** @var list<string> */
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 255)])]
    public array $plugins = [];

    /** @var list<string> */
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 255)])]
    public array $themes = [];

    /** @var list<string> */
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 255)])]
    public array $languages = [];
}
