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

namespace App\State\Admin\Group;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminGroup;
use App\ApiResource\Input\Admin\GroupInput;
use App\DataMapper\UserMapper;
use App\Entity\Group;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use App\State\Admin\User\AdminUserPolicy;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<GroupInput|AdminGroup, AdminGroup|null>
 */
final readonly class AdminGroupProcessor implements ProcessorInterface
{
    public function __construct(
        private GroupRepository $groupRepository,
        private UserRepository $userRepository,
        private UserMapper $userMapper,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminGroup
    {
        if ($operation instanceof DeleteOperationInterface) {
            if ($data instanceof AdminGroup) {
                $this->groupRepository->deleteByGroupIds([$data->id]);
                $this->userMapper->invalidateUserCache();
            }

            return null;
        }

        if (!$data instanceof GroupInput) {
            return null;
        }

        $id = $uriVariables['id'] ?? null;
        $group = new Group();
        if ($id !== null) {
            $group = is_int($id) ? $this->groupRepository->find($id) : null;
            if (!$group instanceof Group) {
                throw new NotFoundHttpException('Group not found.');
            }
        } elseif ($data->name === null) {
            throw AdminUserPolicy::invalid('name', 'This value should not be blank.');
        }

        if ($data->name !== null) {
            $name = trim($data->name);
            $existing = $this->groupRepository->findOneBy(['name' => $name]);
            if ($existing instanceof Group && $existing->getId() !== $id) {
                throw AdminUserPolicy::invalid('name', 'This name is already used by another group.');
            }

            $group->setName($name);
        }

        if ($data->isDefault !== null) {
            $group->setIsDefault($data->isDefault);
        }

        if ($data->userIds !== null) {
            $userIds = array_values(array_unique($data->userIds));
            $users = $this->userRepository->findBy(['id' => $userIds]);
            if (count($users) !== count($userIds)) {
                throw AdminUserPolicy::invalid('userIds', 'Some users do not exist.');
            }

            foreach ($group->getUsers()->toArray() as $user) {
                if (!in_array($user, $users, true)) {
                    $user->removeGroup($group);
                }
            }

            foreach ($users as $user) {
                $user->addGroup($group);
            }
        }

        $group->setLastModified(new DateTime());
        $this->entityManager->persist($group);
        $this->entityManager->flush();
        $this->userMapper->invalidateUserCache();

        return AdminGroupProvider::create($group);
    }
}
