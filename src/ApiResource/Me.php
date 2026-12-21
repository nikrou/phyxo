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

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\State\Me\MeProvider;

#[ApiResource(
    shortName: 'Me',
    description: 'The user the current request is authenticated as (session cookie or API token).',
    operations: [
        new Get(
            uriTemplate: '/me',
            openapi: new OpenApiOperation(summary: 'Get the current user', description: 'Returns the authenticated user.'),
            security: "is_granted('IS_AUTHENTICATED')",
            provider: MeProvider::class,
        ),
    ],
)]
final class Me
{
    public function __construct(
        public int $id,
        public string $username,
        public ?string $mailAddress,
        public ?string $status,
        public ?string $language,
        public ?string $theme,
    ) {
    }
}
