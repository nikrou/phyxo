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

namespace App\ApiResource\Input;

use Symfony\Component\Validator\Constraints as Assert;

final class AddImagesToCaddieInput
{
    /**
     * @var list<int>
     */
    #[Assert\NotBlank]
    #[Assert\Count(max: 1000)]
    #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
    public array $imageIds = [];
}
