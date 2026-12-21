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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\Admin\GroupInput;
use App\State\Admin\Group\AdminGroupProcessor;
use App\State\Admin\Group\AdminGroupProvider;
use DateTimeInterface;

#[ApiResource(
    shortName: 'AdminGroup',
    description: 'Groups of users, to give them access to private albums together.',
    operations: [
        new GetCollection(
            uriTemplate: '/groups',
            openapi: new OpenApiOperation(summary: 'List groups', description: 'Lists the groups, by name.'),
            parameters: [
                'name' => new QueryParameter(schema: ['type' => 'string'], description: 'Only groups whose name contains this text.'),
            ],
        ),
        new Get(uriTemplate: '/groups/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get a group')),
        new Post(uriTemplate: '/groups', input: GroupInput::class, processor: AdminGroupProcessor::class, openapi: new OpenApiOperation(summary: 'Create a group')),
        new Patch(uriTemplate: '/groups/{id}', requirements: ['id' => '\d+'], input: GroupInput::class, processor: AdminGroupProcessor::class, openapi: new OpenApiOperation(summary: 'Update a group')),
        new Delete(uriTemplate: '/groups/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Delete a group', description: 'Deletes a group; its users are kept.'), processor: AdminGroupProcessor::class),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminGroupProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class AdminGroup
{
    /**
     * @param list<int> $userIds
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(description: 'New users join the default groups.')]
        public bool $isDefault,
        public array $userIds,
        public ?DateTimeInterface $lastModified,
    ) {
    }
}
