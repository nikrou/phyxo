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
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\ImageRating;
use App\ApiResource\Input\RateImageInput;
use App\DataMapper\RateMapper;
use App\State\Image\VisibleImageFinder;
use Override;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<RateImageInput, ImageRating>
 */
final readonly class RateImageProcessor implements ProcessorInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private ImageRatingFactory $imageRatingFactory,
        private RateMapper $rateMapper,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ImageRating
    {
        $this->imageRatingFactory->assertRatingEnabled();
        if (!$this->imageRatingFactory->canRate()) {
            throw new AccessDeniedException('Guests are not allowed to rate images.');
        }

        [$image] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);

        $allowedRates = $this->imageRatingFactory->getAllowedRates();
        if (!in_array($data->rate, $allowedRates, true)) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation(sprintf('The rate must be one of %s.', implode(', ', $allowedRates)), null, [], $data, 'rate', $data->rate)]));
        }

        $anonymousId = $this->imageRatingFactory->getAnonymousId($context);
        $result = $this->rateMapper->ratePicture((int) $image->getId(), $data->rate, $anonymousId, $anonymousId);

        return $this->imageRatingFactory->create($image, $context, $result['score']);
    }
}
