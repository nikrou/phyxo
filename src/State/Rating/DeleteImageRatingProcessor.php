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
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ImageRating;
use App\DataMapper\RateMapper;
use Override;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<ImageRating, null>
 */
final readonly class DeleteImageRatingProcessor implements ProcessorInterface
{
    public function __construct(
        private ImageRatingFactory $imageRatingFactory,
        private RateMapper $rateMapper,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if (!$this->imageRatingFactory->canRate()) {
            throw new AccessDeniedException('Guests are not allowed to rate images.');
        }

        // the image has already been checked by the provider
        $this->rateMapper->deleteUserRate($data->imageId, $this->imageRatingFactory->getAnonymousId($context));

        return null;
    }
}
