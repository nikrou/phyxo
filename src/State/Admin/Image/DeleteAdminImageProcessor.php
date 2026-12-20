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

namespace App\State\Admin\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminImage;
use App\DataMapper\ImageMapper;
use App\DataMapper\UserMapper;
use Override;
use RuntimeException;

/**
 * @implements ProcessorInterface<AdminImage, null>
 */
final readonly class DeleteAdminImageProcessor implements ProcessorInterface
{
    public function __construct(
        private ImageMapper $imageMapper,
        private UserMapper $userMapper,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if ($this->imageMapper->deleteElements([$data->id], true) !== 1) {
            throw new RuntimeException(sprintf('The files of image %d could not be deleted.', $data->id));
        }

        $this->userMapper->invalidateUserCache();

        return null;
    }
}
