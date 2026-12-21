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
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\Admin\IgnoredUpdatesInput;
use App\State\Admin\Extension\IgnoredUpdatesProcessor;
use App\State\Admin\Extension\IgnoredUpdatesProvider;

#[ApiResource(
    shortName: 'IgnoredUpdates',
    description: 'Extensions whose new versions are not proposed.',
    operations: [
        new Get(security: "is_granted('ROLE_ADMIN')", openapi: new OpenApiOperation(summary: 'List the ignored updates')),
        new Put(
            openapi: new OpenApiOperation(summary: 'Replace the ignored updates', description: 'Replaces the extensions whose new versions are not proposed. Webmasters only.'),
            security: "is_granted('ROLE_WEBMASTER')",
            input: IgnoredUpdatesInput::class,
            processor: IgnoredUpdatesProcessor::class,
        ),
    ],
    uriTemplate: '/updates/ignored',
    routePrefix: '/admin',
    provider: IgnoredUpdatesProvider::class,
)]
final class IgnoredUpdates
{
    /**
     * @param list<string> $plugins
     * @param list<string> $themes
     * @param list<string> $languages
     */
    public function __construct(
        public array $plugins,
        public array $themes,
        public array $languages,
        #[ApiProperty(identifier: true)]
        public string $id = 'ignored',
    ) {
    }
}
