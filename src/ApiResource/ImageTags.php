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
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\SetImageTagsInput;
use App\State\Tag\ImageTagsProvider;
use App\State\Tag\SetImageTagsProcessor;

#[ApiResource(
    shortName: 'ImageTags',
    description: 'Tags of an image as visitors change them, when the gallery lets them add or delete tags. Depending on the configuration, a change applies at once or waits for an administrator.',
    operations: [
        new Get(
            openapi: new OpenApiOperation(summary: 'Get the tags of an image', description: 'Returns the tags of a visible image, with the changes the current user asked for that wait for an administrator, and what the current user may change. The changes asked by other users are not returned.'),
        ),
        new Put(
            openapi: new OpenApiOperation(summary: 'Replace the tags of an image', description: 'Replaces the tags of a visible image. Adding tags needs the permission to add tags, removing tags the permission to delete them. A change of the current user waiting for an administrator is part of the list: leaving out a tag to add withdraws the request, sending a tag to delete cancels its deletion.'),
            input: SetImageTagsInput::class,
            read: false,
            processor: SetImageTagsProcessor::class,
            allowCreate: true,
        ),
    ],
    uriTemplate: '/images/{imageId}/tags',
    uriVariables: ['imageId'],
    requirements: ['imageId' => '\d+'],
    provider: ImageTagsProvider::class,
)]
final class ImageTags
{
    /**
     * @param list<ImageTagItem> $tags
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $imageId,
        #[ApiProperty(genId: false)]
        public array $tags,
        public bool $canAdd,
        public bool $canDelete,
        #[ApiProperty(description: 'Whether tags that do not exist yet may be added, by name.')]
        public bool $canCreate,
    ) {
    }
}
