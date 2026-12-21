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
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\ApiResource\Input\Admin\UpdateImageInput;
use App\State\Admin\Image\AdminImageProvider;
use App\State\Admin\Image\DeleteAdminImageProcessor;
use App\State\Admin\Image\UpdateAdminImageProcessor;
use App\State\Admin\Image\UploadAdminImageProcessor;
use ArrayObject;
use DateTimeInterface;

#[ApiResource(
    shortName: 'AdminImage',
    description: 'Images as administrators manage them: every image, whatever its albums and privacy level.',
    operations: [
        new GetCollection(
            uriTemplate: '/images',
            openapi: new OpenApiOperation(summary: 'List images', description: 'Lists the images, by id. Also used to check whether files already exist in the gallery.'),
            parameters: [
                'album' => new QueryParameter(schema: ['type' => 'integer', 'minimum' => 1], description: 'Only images directly in this album.'),
                'md5sum' => new QueryParameter(schema: ['type' => 'string'], description: 'Comma separated checksums of files: only images with one of them.'),
                'file' => new QueryParameter(schema: ['type' => 'string'], description: 'Comma separated file names: only images with one of them.'),
            ],
        ),
        new Get(uriTemplate: '/images/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get an image')),
        new Post(
            uriTemplate: '/images',
            inputFormats: ['multipart' => ['multipart/form-data']],
            openapi: new OpenApiOperation(
                summary: 'Upload an image',
                description: 'Adds an image to the gallery, in the given albums. A file larger than the upload limits of the server is sent in chunks, one request each, with uploadId, chunk and chunks.',
                responses: [
                    '202' => new OpenApiResponse('A chunk was received; the next one is expected.'),
                ],
                requestBody: new RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => new MediaType(new ArrayObject([
                            'type' => 'object',
                            'required' => ['file'],
                            'properties' => [
                                'file' => ['type' => 'string', 'format' => 'binary'],
                                'albumIds[]' => ['type' => 'array', 'items' => ['type' => 'integer']],
                                'name' => ['type' => 'string'],
                                'level' => ['type' => 'integer', 'enum' => [0, 1, 2, 4, 8]],
                                'fileName' => ['type' => 'string', 'description' => 'Name of the file, instead of the one of the "file" part.'],
                                'uploadId' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$', 'description' => 'Chosen by the client, the same for all the chunks of a file.'],
                                'chunk' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Index of the chunk sent, from 0, in order.'],
                                'chunks' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Number of chunks of the file. Each chunk but the last one gets 202 and no content.'],
                            ],
                        ])),
                    ]),
                ),
            ),
            deserialize: false,
            processor: UploadAdminImageProcessor::class,
        ),
        new Patch(
            uriTemplate: '/images/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Update an image', description: 'Changes the properties of an image. albumIds and tagIds replace the current albums and tags.'),
            input: UpdateImageInput::class,
            processor: UpdateAdminImageProcessor::class,
        ),
        new Delete(
            uriTemplate: '/images/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Delete an image', description: 'Deletes an image, its files, comments, rates and favorites.'),
            processor: DeleteAdminImageProcessor::class,
        ),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminImageProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class AdminImage
{
    /**
     * @param list<int> $albumIds
     * @param list<int> $tagIds
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public ?string $description,
        public ?string $author,
        public string $file,
        public ?string $md5sum,
        #[ApiProperty(description: 'Privacy level: 0 everybody, 1 contacts, 2 friends, 4 family, 8 administrators.')]
        public int $level,
        public ?int $width,
        public ?int $height,
        #[ApiProperty(description: 'In kilobytes.')]
        public ?int $filesize,
        public int $hits,
        public ?float $ratingScore,
        public ?DateTimeInterface $dateCreation,
        public ?DateTimeInterface $dateAvailable,
        public array $albumIds,
        #[ApiProperty(description: 'Validated tags.')]
        public array $tagIds,
        public ?string $thumbnailUrl,
    ) {
    }
}
