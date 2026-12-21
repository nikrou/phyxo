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
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\Admin\ThemeInput;
use App\State\Admin\Extension\AdminThemeProcessor;
use App\State\Admin\Extension\AdminThemeProvider;

#[ApiResource(
    shortName: 'AdminTheme',
    description: 'Themes of the public gallery. Only webmasters change them.',
    operations: [
        new GetCollection(uriTemplate: '/themes', openapi: new OpenApiOperation(summary: 'List themes', description: 'Lists the themes, by name.'), paginationEnabled: false),
        new Get(uriTemplate: '/themes/{id}', requirements: ['id' => '[^/]+'], openapi: new OpenApiOperation(summary: 'Get a theme')),
        new Patch(
            uriTemplate: '/themes/{id}',
            requirements: ['id' => '[^/]+'],
            openapi: new OpenApiOperation(summary: 'Update a theme', description: 'Activates or deactivates a theme, or makes it the default theme: the users of the previous default theme move to the new one.'),
            input: ThemeInput::class,
            security: "is_granted('ROLE_WEBMASTER')",
            processor: AdminThemeProcessor::class,
        ),
        new Delete(uriTemplate: '/themes/{id}', requirements: ['id' => '[^/]+'], openapi: new OpenApiOperation(summary: 'Delete a theme', description: 'Deletes the files of an inactive theme no other theme depends on.'), security: "is_granted('ROLE_WEBMASTER')", processor: AdminThemeProcessor::class),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminThemeProvider::class,
)]
final class AdminTheme
{
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Name of the theme directory.')]
        public string $id,
        public string $name,
        public ?string $version,
        public string $description,
        public string $author,
        #[ApiProperty(description: 'Theme this theme is based on.')]
        public ?string $parent,
        public bool $active,
        #[ApiProperty(description: 'Theme of the guest user and of new users.')]
        public bool $isDefault,
        #[ApiProperty(description: 'The theme is active but its files are gone.')]
        public bool $missing,
    ) {
    }
}
