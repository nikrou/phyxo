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

namespace App\State\ApiToken;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ApiToken;
use App\ApiResource\Input\CreateApiTokenInput;
use App\Entity\User;
use App\Security\ApiTokenManager;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<CreateApiTokenInput, ApiToken>
 */
final readonly class CreateApiTokenProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private ApiTokenManager $apiTokenManager,
    ) {
    }

    /**
     * @param array<string, mixed>&array{request?: Request} $context
     */
    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ApiToken
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        // a leaked token must not be usable to mint new (possibly non-expiring) tokens
        $request = $context['request'] ?? null;
        if ($request instanceof Request && $this->security->getFirewallConfig($request)?->getName() === 'api_token') {
            throw new AccessDeniedException('API tokens cannot be created with an API token.');
        }

        [$apiToken, $plainToken] = $this->apiTokenManager->create($user, trim($data->name), $data->expiresAt, $data->toScopes());

        return ApiToken::fromEntity($apiToken, $plainToken);
    }
}
