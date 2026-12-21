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
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Admin\User\DeleteUserRatesProcessor;
use App\State\Admin\User\UserRatesProvider;

#[ApiResource(
    shortName: 'UserRates',
    description: 'Rates given by a user. Guests share the guest user and are told apart by an anonymous id.',
    operations: [
        new Get(openapi: new OpenApiOperation(summary: 'Count the rates of a user', description: 'Returns the number of rates given by a user.')),
        new Delete(
            openapi: new OpenApiOperation(summary: 'Delete the rates of a user', description: 'Removes rates given by a user, and updates the rating of the images.'),
            parameters: [
                'image' => new QueryParameter(schema: ['type' => 'integer'], description: 'Only the rate on this image.'),
                'anonymousId' => new QueryParameter(schema: ['type' => 'string'], description: 'Only the rates of this guest.'),
            ],
            processor: DeleteUserRatesProcessor::class,
        ),
    ],
    uriTemplate: '/users/{userId}/rates',
    uriVariables: ['userId'],
    requirements: ['userId' => '\d+'],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: UserRatesProvider::class,
)]
final class UserRates
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $userId,
        public int $count,
    ) {
    }
}
