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
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\Admin\AlbumPermissionsInput;
use App\State\Admin\Album\AlbumPermissionsProcessor;
use App\State\Admin\Album\AlbumPermissionsProvider;

#[ApiResource(
    shortName: 'AlbumPermissions',
    description: 'Users and groups allowed to see a private album. Administrators see all the albums of the administration.',
    operations: [
        new Get(openapi: new OpenApiOperation(summary: 'Get the permissions of an album', description: 'Returns the users and groups allowed to see an album.')),
        new Put(
            openapi: new OpenApiOperation(summary: 'Replace the permissions of an album', description: 'Replaces the users and groups allowed to see a private album. They are also allowed on its private parents, so that the album can be reached; those removed are also removed from its sub-albums.'),
            input: AlbumPermissionsInput::class,
            processor: AlbumPermissionsProcessor::class,
        ),
    ],
    uriTemplate: '/albums/{albumId}/permissions',
    uriVariables: ['albumId'],
    requirements: ['albumId' => '\d+'],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AlbumPermissionsProvider::class,
)]
final class AlbumPermissions
{
    /**
     * @param list<int> $userIds
     * @param list<int> $groupIds
     * @param list<int> $groupUserIds
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $albumId,
        #[ApiProperty(description: 'Permissions only apply to private albums: everybody sees public ones.')]
        public string $status,
        public array $userIds,
        public array $groupIds,
        #[ApiProperty(description: 'Users allowed through their groups.')]
        public array $groupUserIds,
    ) {
    }
}
