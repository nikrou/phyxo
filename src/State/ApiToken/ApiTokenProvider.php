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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ApiToken;
use App\Entity\ApiToken as ApiTokenEntity;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Only ever returns tokens owned by the authenticated user.
 *
 * @implements ProviderInterface<ApiToken>
 */
final readonly class ApiTokenProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private ApiTokenRepository $apiTokenRepository,
    ) {
    }

    /**
     * @return ApiToken|list<ApiToken>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ApiToken|array|null
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        if ($operation instanceof CollectionOperationInterface) {
            return array_map(ApiToken::fromEntity(...), $this->apiTokenRepository->findByUser($user));
        }

        $id = $uriVariables['id'] ?? null;
        if (!is_int($id)) {
            return null;
        }

        $apiToken = $this->apiTokenRepository->findOneForUser($id, $user);

        return $apiToken instanceof ApiTokenEntity ? ApiToken::fromEntity($apiToken) : null;
    }
}
