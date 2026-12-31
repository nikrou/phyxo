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

namespace App\Form\Model;

class SizesConfigurationModel
{
    public bool $original_resize;
    public ?int $original_resize_maxwidth = null;
    public ?int $original_resize_maxheight = null;
    public ?int $original_resize_quality = null;
    /** @var array<string, PhotoSizeModel> */
    public array $sizes = [];
    public ?int $quality = null;
    /** @var list<string> */
    public array $deleted_custom_sizes = [];
}
