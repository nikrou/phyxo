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
use App\ApiResource\Input\Admin\PluginInput;
use App\State\Admin\Extension\AdminPluginProcessor;
use App\State\Admin\Extension\AdminPluginProvider;

#[ApiResource(
    shortName: 'AdminPlugin',
    description: 'Plugins found in the plugins directory, and those installed whose directory is missing. Only webmasters change them.',
    operations: [
        new GetCollection(uriTemplate: '/plugins', openapi: new OpenApiOperation(summary: 'List plugins', description: 'Lists the plugins, by name.'), paginationEnabled: false),
        new Get(uriTemplate: '/plugins/{id}', requirements: ['id' => '[^/]+'], openapi: new OpenApiOperation(summary: 'Get a plugin')),
        new Patch(
            uriTemplate: '/plugins/{id}',
            requirements: ['id' => '[^/]+'],
            openapi: new OpenApiOperation(summary: 'Update a plugin', description: 'Installs, activates, deactivates or uninstalls a plugin. Uninstalling a plugin removes its data.'),
            input: PluginInput::class,
            security: "is_granted('ROLE_WEBMASTER')",
            processor: AdminPluginProcessor::class,
        ),
        new Delete(uriTemplate: '/plugins/{id}', requirements: ['id' => '[^/]+'], openapi: new OpenApiOperation(summary: 'Delete a plugin', description: 'Uninstalls a plugin and deletes its files.'), security: "is_granted('ROLE_WEBMASTER')", processor: AdminPluginProcessor::class),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminPluginProvider::class,
)]
final class AdminPlugin
{
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Name of the plugin directory.')]
        public string $id,
        public string $name,
        #[ApiProperty(description: 'Version of the plugin files.')]
        public ?string $version,
        public string $description,
        public string $author,
        #[ApiProperty(description: 'uninstalled, inactive, active, or missing when the plugin is installed but its files are gone.')]
        public string $state,
        #[ApiProperty(description: 'Version recorded when the plugin was installed or updated.')]
        public ?string $installedVersion,
    ) {
    }
}
