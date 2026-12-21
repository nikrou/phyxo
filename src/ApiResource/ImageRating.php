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

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\RateImageInput;
use App\State\Rating\DeleteImageRatingProcessor;
use App\State\Rating\ImageRatingProvider;
use App\State\Rating\RateImageProcessor;

#[ApiResource(
    shortName: 'ImageRating',
    description: 'Rating of an image, and the rate given by the current user. Guests rate an image by their IP address, when the gallery allows them to.',
    operations: [
        new Get(
            openapi: new OpenApiOperation(summary: 'Get the rating of an image', description: 'Returns the rating of an image and the rate given by the current user.'),
        ),
        new Put(
            openapi: new OpenApiOperation(summary: 'Rate an image', description: 'Rates an image, replacing the previous rate of the current user.'),
            input: RateImageInput::class,
            read: false,
            processor: RateImageProcessor::class,
            allowCreate: true,
        ),
        new Delete(
            openapi: new OpenApiOperation(summary: 'Remove my rate', description: 'Removes the rate given by the current user.'),
            processor: DeleteImageRatingProcessor::class,
        ),
    ],
    uriTemplate: '/images/{imageId}/rating',
    uriVariables: ['imageId'],
    requirements: ['imageId' => '\d+'],
    provider: ImageRatingProvider::class,
)]
final class ImageRating
{
    /**
     * @param list<int> $allowedRates
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $imageId,
        #[ApiProperty(description: 'Bayesian average of the rates, used to sort images by rating.')]
        public ?float $score,
        public ?float $average,
        public int $count,
        #[ApiProperty(description: 'Rate given by the current user, if any.')]
        public ?int $userRate,
        #[ApiProperty(description: 'Rates accepted by the gallery.')]
        public array $allowedRates,
    ) {
    }
}
