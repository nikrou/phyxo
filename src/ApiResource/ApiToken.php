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
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\CreateApiTokenInput;
use App\Entity\ApiToken as ApiTokenEntity;
use App\Enum\ApiTokenScope;
use App\State\ApiToken\ApiTokenProvider;
use App\State\ApiToken\CreateApiTokenProcessor;
use App\State\ApiToken\RevokeApiTokenProcessor;
use DateTimeImmutable;

#[ApiResource(
    shortName: 'ApiToken',
    description: 'Personal API tokens of the authenticated user, sent as "Authorization: Bearer <token>". The scopes of a token limit what it can do: "read" for the requests that only read, "write" for the requests that change data, and "admin", in addition, for the operations under /api/admin.',
    operations: [
        new GetCollection(
            uriTemplate: '/me/tokens',
            openapi: new OpenApiOperation(summary: 'List my tokens', description: 'Lists the API tokens of the authenticated user.'),
            paginationEnabled: false,
        ),
        new Get(
            uriTemplate: '/me/tokens/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Get a token'),
        ),
        new Post(
            uriTemplate: '/me/tokens',
            openapi: new OpenApiOperation(summary: 'Create a token', description: 'Creates an API token. The token value is only returned in this response. Requires a session: an API token cannot create other tokens. Without scopes, the token can only read. The scopes of a token cannot be changed later.'),
            input: CreateApiTokenInput::class,
            processor: CreateApiTokenProcessor::class,
        ),
        new Delete(
            uriTemplate: '/me/tokens/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Revoke a token', description: 'Revokes an API token.'),
            processor: RevokeApiTokenProcessor::class,
        ),
    ],
    security: "is_granted('IS_AUTHENTICATED')",
    provider: ApiTokenProvider::class,
)]
final class ApiToken
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['read', 'write', 'admin']]])]
        public array $scopes,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $expiresAt = null,
        public ?DateTimeImmutable $lastUsedAt = null,
        #[ApiProperty(description: 'Plain token value, only returned when the token is created.')]
        public ?string $token = null,
    ) {
    }

    public static function fromEntity(ApiTokenEntity $apiToken, ?string $plainToken = null): self
    {
        return new self(
            (int) $apiToken->getId(),
            $apiToken->getName(),
            array_map(static fn (ApiTokenScope $scope): string => $scope->value, $apiToken->getScopes()),
            $apiToken->getCreatedAt(),
            $apiToken->getExpiresAt(),
            $apiToken->getLastUsedAt(),
            $plainToken,
        );
    }
}
