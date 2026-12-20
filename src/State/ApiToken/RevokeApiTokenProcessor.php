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
use App\Entity\ApiToken as ApiTokenEntity;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use App\Security\ApiTokenManager;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<ApiToken, null>
 */
final readonly class RevokeApiTokenProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private ApiTokenRepository $apiTokenRepository,
        private ApiTokenManager $apiTokenManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $apiToken = $this->apiTokenRepository->findOneForUser($data->id, $user);
        if (!$apiToken instanceof ApiTokenEntity) {
            throw new NotFoundHttpException();
        }

        $this->apiTokenManager->revoke($apiToken);

        return null;
    }
}
