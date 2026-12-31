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

use App\Enum\WatermarkPosition;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class WatermarkConfigurationModel
{
    public ?string $file = null;
    public ?UploadedFile $new_file = null;
    public ?WatermarkPosition $position = null;
    public ?int $xpos = null;
    public ?int $ypos = null;
    public ?int $xrepeat = null;
    public ?int $opacity = null;
    public ?int $min_width = null;
    public ?int $min_height = null;
}
