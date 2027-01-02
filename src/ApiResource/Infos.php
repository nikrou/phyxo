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
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Infos\InfosProvider;
use DateTimeInterface;

#[ApiResource(
    shortName: 'Infos',
    description: 'General figures about the gallery, for administrators.',
    operations: [
        new Get(
            uriTemplate: '/admin/infos',
            openapi: new OpenApiOperation(summary: 'Get figures about the gallery', description: 'Returns general figures about the gallery.'),
            security: "is_granted('ROLE_ADMIN')",
        ),
    ],
    provider: InfosProvider::class,
)]
final class Infos
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $version,
        public int $nbImages,
        public int $nbAlbums,
        #[ApiProperty(description: 'Number of links between images and albums.')]
        public int $nbImageAlbums,
        public int $nbTags,
        #[ApiProperty(description: 'Number of links between images and tags.')]
        public int $nbImageTags,
        public int $nbUsers,
        public int $nbGroups,
        public int $nbComments,
        public int $nbUnvalidatedComments,
        #[ApiProperty(description: 'Date the first image was added.')]
        public ?DateTimeInterface $firstDate,
    ) {
    }
}
