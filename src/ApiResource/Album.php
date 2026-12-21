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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Album\AlbumProvider;
use DateTimeInterface;

#[ApiResource(
    shortName: 'Album',
    description: 'An album as the current user (or the guest user) is allowed to see it: counters only take visible images into account.',
    operations: [
        new GetCollection(
            openapi: new OpenApiOperation(summary: 'List albums', description: 'Lists the albums visible to the current user, in the gallery order.'),
            parameters: [
                'parent' => new QueryParameter(
                    schema: ['type' => 'integer', 'minimum' => 0],
                    description: 'Only the direct sub-albums of this album; 0 for top-level albums. All visible albums when omitted.',
                ),
            ],
        ),
        new Get(requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get an album')),
    ],
    provider: AlbumProvider::class,
    paginationItemsPerPage: 30,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 100,
)]
final class Album
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public ?string $description,
        public ?int $parentId,
        #[ApiProperty(description: 'Number of visible images directly in the album.')]
        public int $imageCount,
        #[ApiProperty(description: 'Number of visible images in the album and its sub-albums.')]
        public int $totalImageCount,
        #[ApiProperty(description: 'Number of visible direct sub-albums.')]
        public int $albumCount,
        #[ApiProperty(description: 'Number of visible sub-albums, at any depth.')]
        public int $totalAlbumCount,
        #[ApiProperty(description: 'Date the last visible image was added to the album.')]
        public ?DateTimeInterface $lastImageDate,
        #[ApiProperty(description: 'Date the last visible image was added to the album or one of its sub-albums.')]
        public ?DateTimeInterface $lastImageDateInSubAlbums,
        public ?int $representativeImageId,
        public ?string $thumbnailUrl,
        #[ApiProperty(description: 'Page of the album on the gallery.')]
        public string $url,
    ) {
    }
}
