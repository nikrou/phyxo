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

namespace App\ApiResource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Admin\Derivative\MissingDerivativeProvider;

#[ApiResource(
    shortName: 'MissingDerivative',
    description: 'Image sizes that have not been generated yet. Requesting the url generates the file.',
    operations: [
        new GetCollection(
            uriTemplate: '/missing-derivatives',
            openapi: new OpenApiOperation(summary: 'List the missing image sizes', description: 'Lists the sizes of the given images that are not generated yet, with the url that generates them.'),
            parameters: [
                'images' => new QueryParameter(
                    schema: ['type' => 'string'],
                    description: 'Comma separated image ids, at most 500.',
                    required: true,
                ),
                'types' => new QueryParameter(
                    schema: ['type' => 'string'],
                    description: 'Comma separated sizes (square, thumb, 2small, xsmall, small, medium, large, xlarge, xxlarge); all the sizes in use when omitted.',
                ),
            ],
            paginationEnabled: false,
        ),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: MissingDerivativeProvider::class,
)]
final class MissingDerivative
{
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Image id and size.')]
        public string $id,
        public int $imageId,
        public string $type,
        public string $url,
    ) {
    }
}
