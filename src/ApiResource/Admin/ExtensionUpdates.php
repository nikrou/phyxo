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
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Admin\Extension\ExtensionUpdatesProvider;

#[ApiResource(
    shortName: 'ExtensionUpdates',
    description: 'New versions of Phyxo and of the extensions, found on the update servers.',
    operations: [
        new Get(
            uriTemplate: '/updates',
            openapi: new OpenApiOperation(summary: 'Check for new versions', description: 'Asks the update servers for new versions. Returns 503 when the servers cannot be reached.'),
        ),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: ExtensionUpdatesProvider::class,
)]
final class ExtensionUpdates
{
    /**
     * @param list<array{type: string, id: string, name: string, version: string, newVersion: string, ignored: bool}> $extensions
     */
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Current version of Phyxo.')]
        public string $version,
        #[ApiProperty(description: 'Last version of the current branch, when it is newer. Always null for a development version.')]
        public ?string $minorUpgrade,
        #[ApiProperty(description: 'Last version of a newer branch. Always null for a development version.')]
        public ?string $majorUpgrade,
        #[ApiProperty(description: 'Extensions with a new version: type (plugins, themes, languages), id, name, version, newVersion, and ignored when its new versions are not proposed.')]
        public array $extensions,
    ) {
    }
}
