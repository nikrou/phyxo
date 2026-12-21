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
use App\ApiResource\Input\Admin\TagInput;
use App\State\Admin\Tag\AdminTagProcessor;
use App\State\Admin\Tag\AdminTagProvider;
use DateTimeInterface;

#[ApiResource(
    shortName: 'AdminTag',
    description: 'All the tags, including those on no image.',
    operations: [
        new GetCollection(
            uriTemplate: '/tags',
            openapi: new OpenApiOperation(summary: 'List tags', description: 'Lists all the tags, by name.'),
            parameters: [
                'name' => new QueryParameter(schema: ['type' => 'string'], description: 'Only tags whose name contains this text.'),
            ],
        ),
        new Get(uriTemplate: '/tags/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get a tag')),
        new Post(uriTemplate: '/tags', input: TagInput::class, processor: AdminTagProcessor::class, openapi: new OpenApiOperation(summary: 'Create a tag')),
        new Patch(uriTemplate: '/tags/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Rename a tag', description: 'Renames a tag.'), input: TagInput::class, processor: AdminTagProcessor::class),
        new Delete(uriTemplate: '/tags/{id}', requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Delete a tag', description: 'Deletes a tag and removes it from its images.'), processor: AdminTagProcessor::class),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminTagProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class AdminTag
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $urlName,
        #[ApiProperty(description: 'Number of images the tag is validated on.')]
        public int $imageCount,
        public ?DateTimeInterface $lastModified,
    ) {
    }
}
