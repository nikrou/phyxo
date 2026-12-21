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
use App\ApiResource\Input\Admin\LanguageInput;
use App\State\Admin\Extension\AdminLanguageProcessor;
use App\State\Admin\Extension\AdminLanguageProvider;

#[ApiResource(
    shortName: 'AdminLanguage',
    description: 'Languages the gallery is translated in. Only webmasters change them.',
    operations: [
        new GetCollection(uriTemplate: '/languages', openapi: new OpenApiOperation(summary: 'List languages', description: 'Lists the languages, by name.'), paginationEnabled: false),
        new Get(uriTemplate: '/languages/{id}', requirements: ['id' => '[a-z]{2}_[A-Z]{2}'], openapi: new OpenApiOperation(summary: 'Get a language')),
        new Patch(
            uriTemplate: '/languages/{id}',
            requirements: ['id' => '[a-z]{2}_[A-Z]{2}'],
            openapi: new OpenApiOperation(summary: 'Update a language', description: 'Activates or deactivates a language, or makes it the default language of the guest user and of new users.'),
            input: LanguageInput::class,
            security: "is_granted('ROLE_WEBMASTER')",
            processor: AdminLanguageProcessor::class,
        ),
        new Delete(uriTemplate: '/languages/{id}', requirements: ['id' => '[a-z]{2}_[A-Z]{2}'], openapi: new OpenApiOperation(summary: 'Delete a language', description: 'Deactivates a language and deletes its translation files; the default language cannot be deleted.'), security: "is_granted('ROLE_WEBMASTER')", processor: AdminLanguageProcessor::class),
    ],
    routePrefix: '/admin',
    security: "is_granted('ROLE_ADMIN')",
    provider: AdminLanguageProvider::class,
)]
final class AdminLanguage
{
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Language code, like en_GB.')]
        public string $id,
        public string $name,
        public ?string $version,
        public string $author,
        public bool $active,
        public bool $isDefault,
    ) {
    }
}
