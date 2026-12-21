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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\AddImagesToCaddieInput;
use App\State\Caddie\AddImagesToCaddieProcessor;

#[ApiResource(
    shortName: 'Caddie',
    description: 'The caddie (batch manager selection) of the authenticated administrator.',
    operations: [
        new Post(
            uriTemplate: '/admin/caddie/images',
            status: 204,
            openapi: new OpenApiOperation(summary: 'Add images to the caddie', description: 'Adds images to the caddie of the authenticated user.'),
            input: AddImagesToCaddieInput::class,
            output: false,
            processor: AddImagesToCaddieProcessor::class,
        ),
    ],
    security: "is_granted('ROLE_ADMIN')",
)]
final class Caddie
{
}
