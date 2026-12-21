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
use App\ApiResource\Input\Admin\CreateAlbumInput;
use App\ApiResource\Input\Admin\UpdateAlbumInput;
use App\State\Admin\Album\AdminAlbumProcessor;
use App\State\Admin\Album\AdminAlbumProvider;
use App\State\Admin\Album\DeleteAdminAlbumProcessor;
use DateTimeInterface;

#[ApiResource(
    shortName: 'AdminAlbum',
    description: 'Albums as administrators manage them: every album, whatever the permissions of the administrator.',
    operations: [
        new GetCollection(
            uriTemplate: '/albums',
            openapi: new OpenApiOperation(summary: 'List albums', description: 'Lists all the albums, in the gallery order.'),
            parameters: [
                'parent' => new QueryParameter(
                    schema: ['type' => 'integer', 'minimum' => 0],
                    description: 'Only the direct sub-albums of this album; 0 for top-level albums.',
                ),
            ],
        ),
        new Get(uriTemplate: '/albums/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get an album')),
        new Post(
            uriTemplate: '/albums',
            openapi: new OpenApiOperation(summary: 'Create an album', description: 'Creates an album. A private album is granted to its creator and the administrators, or inherits the permissions of its parent depending on the gallery settings.'),
            input: CreateAlbumInput::class,
            processor: AdminAlbumProcessor::class,
        ),
        new Patch(
            uriTemplate: '/albums/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Update an album', description: 'Changes the properties of an album, moves it (parentId, 0 for the gallery root) or sets its representative image (0 to choose one at random).'),
            input: UpdateAlbumInput::class,
            processor: AdminAlbumProcessor::class,
        ),
        new Delete(
            uriTemplate: '/albums/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Delete an album', description: 'Deletes an album and its sub-albums.'),
            parameters: [
                'imageDeletion' => new QueryParameter(
                    schema: ['type' => 'string', 'enum' => ['no_delete', 'delete_orphans', 'force_delete'], 'default' => 'delete_orphans'],
                    description: 'no_delete: keep the images; delete_orphans: delete the images that belong to no other album; force_delete: delete all the images of the albums.',
                ),
            ],
            processor: DeleteAdminAlbumProcessor::class,
        ),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminAlbumProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class AdminAlbum
{
    /**
     * @param list<int> $ancestorIds
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public ?string $description,
        public ?int $parentId,
        #[ApiProperty(description: 'Parent albums, from the top-level one.')]
        public array $ancestorIds,
        #[ApiProperty(description: 'Names of the parent albums and of the album, separated by " / ".')]
        public string $fullName,
        #[ApiProperty(description: 'public or private: a private album is only shown to the users and groups it is granted to.')]
        public string $status,
        #[ApiProperty(description: 'False when the album is locked: only administrators see it.')]
        public bool $visible,
        public bool $commentable,
        public ?int $rank,
        #[ApiProperty(description: 'Number of images directly in the album.')]
        public int $imageCount,
        public ?int $representativeImageId,
        public ?DateTimeInterface $lastModified,
    ) {
    }
}
