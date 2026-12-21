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
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Infos\VersionProvider;

#[ApiResource(
    shortName: 'Version',
    description: 'Version of Phyxo that runs the gallery.',
    operations: [
        new Get(
            uriTemplate: '/version',
            openapi: new OpenApiOperation(summary: 'Get the Phyxo version', description: 'Returns the Phyxo version.'),
        ),
    ],
    provider: VersionProvider::class,
)]
final class Version
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $version,
    ) {
    }
}
