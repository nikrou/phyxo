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
use App\ApiResource\Input\Admin\CreateUserInput;
use App\ApiResource\Input\Admin\UpdateUserInput;
use App\State\Admin\User\AdminUserProcessor;
use App\State\Admin\User\AdminUserProvider;
use App\State\Admin\User\DeleteAdminUserProcessor;
use DateTimeInterface;

#[ApiResource(
    shortName: 'AdminUser',
    description: 'Users of the gallery. Only webmasters can manage administrators and webmasters.',
    operations: [
        new GetCollection(
            uriTemplate: '/users',
            openapi: new OpenApiOperation(summary: 'List users', description: 'Lists the users, by id.'),
            parameters: [
                'username' => new QueryParameter(schema: ['type' => 'string'], description: 'Only users whose name contains this text.'),
                'status' => new QueryParameter(schema: ['type' => 'string'], description: 'Comma separated statuses: guest, normal, admin, webmaster.'),
                'group' => new QueryParameter(schema: ['type' => 'integer'], description: 'Only members of this group.'),
            ],
        ),
        new Get(uriTemplate: '/users/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get a user')),
        new Post(uriTemplate: '/users', openapi: new OpenApiOperation(summary: 'Create a user', description: 'Registers a user; the default groups are given to the user.'), input: CreateUserInput::class, processor: AdminUserProcessor::class),
        new Patch(
            uriTemplate: '/users/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Update a user', description: 'Updates a user. The guest user holds the default preferences of new users; its name, email, password and status cannot be changed.'),
            input: UpdateUserInput::class,
            processor: AdminUserProcessor::class,
        ),
        new Delete(
            uriTemplate: '/users/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Delete a user', description: 'Deletes a user with its comments, favorites and rates; its visits are kept as visits of the guest user. The guest user and the current user cannot be deleted.'),
            processor: DeleteAdminUserProcessor::class,
        ),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminUserProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class AdminUser
{
    /**
     * @param list<int> $groupIds
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $username,
        public ?string $email,
        #[ApiProperty(description: 'guest, normal, admin or webmaster.')]
        public string $status,
        #[ApiProperty(description: 'Privacy level: the user sees images whose level is at most this one.')]
        public int $level,
        public array $groupIds,
        public string $language,
        public string $theme,
        public int $nbImagePage,
        #[ApiProperty(description: 'Number of days images are considered recent.')]
        public int $recentPeriod,
        #[ApiProperty(description: 'Expand all albums in the menu.')]
        public bool $expand,
        public bool $showNbComments,
        public bool $showNbHits,
        #[ApiProperty(description: 'Can see images in high definition.')]
        public bool $enabledHigh,
        public ?DateTimeInterface $registrationDate,
        #[ApiProperty(description: 'Date of the last page seen by the user, from the history.')]
        public ?DateTimeInterface $lastVisit = null,
    ) {
    }
}
