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

namespace App\State\Admin\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminUser;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Repository\UserRepository;
use App\Services\UserRemover;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<AdminUser, null>
 */
final readonly class DeleteAdminUserProcessor implements ProcessorInterface
{
    public function __construct(
        private AdminUserPolicy $policy,
        private UserRepository $userRepository,
        private UserRemover $userRemover,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $user = $this->userRepository->find($data->id);
        if (!$user instanceof User) {
            throw new NotFoundHttpException('User not found.');
        }

        if ($user->getId() === $this->policy->getCurrentUser()->getId()) {
            throw new AccessDeniedException('Users cannot delete themselves.');
        }

        if (AdminUserPolicy::getStatus($user) === UserStatusType::GUEST) {
            throw new AccessDeniedException('The guest user cannot be deleted.');
        }

        $this->policy->denyUnlessCanManage($user);
        $this->userRemover->delete($user);

        return null;
    }
}
