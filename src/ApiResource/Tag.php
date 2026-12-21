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
use App\State\Tag\TagProvider;

#[ApiResource(
    shortName: 'Tag',
    description: 'A tag carried by at least one image visible to the current user (or the guest user).',
    operations: [
        new GetCollection(
            openapi: new OpenApiOperation(summary: 'List tags', description: 'Lists the tags of the images visible to the current user, by name. Images of a tag: GET /api/images?tags[]={id}.'),
            parameters: [
                'name' => new QueryParameter(schema: ['type' => 'string'], description: 'Only tags whose name contains this text.'),
            ],
        ),
        new Get(requirements: ['id' => '\d+'], openapi: new OpenApiOperation(summary: 'Get a tag')),
    ],
    provider: TagProvider::class,
    paginationItemsPerPage: 100,
    paginationClientItemsPerPage: true,
    paginationMaximumItemsPerPage: 500,
)]
final class Tag
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $urlName,
        #[ApiProperty(description: 'Number of visible images carrying the tag.')]
        public int $imageCount,
        #[ApiProperty(description: 'Page of the tag on the gallery.')]
        public string $url,
    ) {
    }
}
