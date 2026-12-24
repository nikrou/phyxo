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

namespace App\State\Tag;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ImageTags;
use App\State\Image\VisibleImageFinder;
use Override;

/**
 * @implements ProviderInterface<ImageTags>
 */
final readonly class ImageTagsProvider implements ProviderInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private ImageTagsFactory $imageTagsFactory,
    ) {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ImageTags
    {
        [$image, $user] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);

        return $this->imageTagsFactory->create($image, $user);
    }
}
