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

namespace App\State\Rating;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ImageRating;
use App\State\Image\VisibleImageFinder;
use Override;

/**
 * @implements ProviderInterface<ImageRating>
 */
final readonly class ImageRatingProvider implements ProviderInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private ImageRatingFactory $imageRatingFactory,
    ) {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ImageRating
    {
        $this->imageRatingFactory->assertRatingEnabled();
        [$image] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);

        return $this->imageRatingFactory->create($image, $context);
    }
}
