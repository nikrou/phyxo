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
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\Admin\ExtensionUpdateInput;
use App\State\Admin\Extension\ExtensionUpdateProcessor;

#[ApiResource(
    shortName: 'ExtensionUpdate',
    description: 'Installation of the new version of an extension.',
    operations: [
        new Post(
            uriTemplate: '/extension-updates',
            status: 204,
            openapi: new OpenApiOperation(summary: 'Install the new version of an extension', description: 'Downloads and installs the last version of an extension from the extensions server. Returns 502 when the download or the installation fails. Webmasters only.'),
            security: "is_granted('ROLE_WEBMASTER')",
            input: ExtensionUpdateInput::class,
            output: false,
            read: false,
            processor: ExtensionUpdateProcessor::class,
        ),
    ],
    routePrefix: '/admin',
)]
final class ExtensionUpdate
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $id = '',
    ) {
    }
}
