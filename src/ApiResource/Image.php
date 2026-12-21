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
use App\State\Image\ImageProvider;
use DateTimeInterface;

#[ApiResource(
    shortName: 'Image',
    description: "An image visible to the current user (or the guest user): its privacy level is not above the user's one and it belongs to at least one album the user can see.",
    operations: [
        new GetCollection(
            openapi: new OpenApiOperation(summary: 'List and search images', description: 'Lists, filters and searches the images visible to the current user.'),
            parameters: [
                'album' => new QueryParameter(schema: ['type' => 'integer', 'minimum' => 1], description: 'Only images of this album.'),
                'recursive' => new QueryParameter(schema: ['type' => 'boolean'], description: 'With "album": also include the images of its sub-albums.'),
                'tags' => new QueryParameter(
                    schema: ['type' => 'array', 'items' => ['type' => 'integer']],
                    description: 'Only images carrying these tags (tags[]=1&tags[]=2).',
                ),
                'tagMode' => new QueryParameter(schema: ['type' => 'string', 'enum' => ['and', 'or']], description: 'With "tags": "and" (default) requires every tag, "or" at least one.'),
                'q' => new QueryParameter(schema: ['type' => 'string'], description: 'Words searched in the name, description, author and file name.'),
                'order' => new QueryParameter(
                    schema: ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'enum' => ['asc', 'desc']]],
                    description: 'Sort, e.g. order[dateCreation]=desc. Fields: ' . self::ORDER_FIELDS_DESCRIPTION . '. Defaults to the gallery order.',
                ),
            ],
        ),
        new Get(requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get an image')),
    ],
    provider: ImageProvider::class,
    paginationItemsPerPage: 30,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 100,
)]
final class Image
{
    /**
     * @var array<string, string>
     */
    public const array ORDER_FIELDS = [
        'id' => 'id',
        'name' => 'name',
        'file' => 'file',
        'dateAvailable' => 'date_available',
        'dateCreation' => 'date_creation',
        'hits' => 'hit',
        'ratingScore' => 'rating_score',
        'filesize' => 'filesize',
    ];

    private const string ORDER_FIELDS_DESCRIPTION = 'id, name, file, dateAvailable, dateCreation, hits, ratingScore, filesize';

    /**
     * @param list<int>                                                    $albumIds
     * @param list<array{id: int, name: string}>                           $tags
     * @param array<string, array{url: string, width: ?int, height: ?int}> $derivatives
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public ?string $description,
        public ?string $author,
        public string $file,
        public ?int $width,
        public ?int $height,
        #[ApiProperty(description: 'File size, in kilobytes.')]
        public ?int $filesize,
        public int $hits,
        public ?float $ratingScore,
        public ?DateTimeInterface $dateCreation,
        #[ApiProperty(description: 'Date the image was added to the gallery.')]
        public ?DateTimeInterface $dateAvailable,
        public ?float $latitude,
        public ?float $longitude,
        #[ApiProperty(description: 'Visible albums the image belongs to.')]
        public array $albumIds,
        #[ApiProperty(description: 'Validated tags of the image.')]
        public array $tags,
        #[ApiProperty(description: 'Page of the image on the gallery.')]
        public ?string $url,
        #[ApiProperty(description: 'Original file, when the user is allowed to download it.')]
        public ?string $downloadUrl,
        #[ApiProperty(description: 'Resized versions of the image, by size (square, thumb, medium...): url, width and height.')]
        public array $derivatives,
    ) {
    }
}
