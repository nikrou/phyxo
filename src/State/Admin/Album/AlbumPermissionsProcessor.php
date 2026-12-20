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

namespace App\State\Admin\Album;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AlbumPermissions;
use App\ApiResource\Input\Admin\AlbumPermissionsInput;
use App\Entity\Album;
use App\Repository\AlbumRepository;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use App\Services\AlbumPermissionManager;
use App\State\Admin\User\AdminUserPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<AlbumPermissionsInput, AlbumPermissions>
 */
final readonly class AlbumPermissionsProcessor implements ProcessorInterface
{
    public function __construct(
        private AlbumRepository $albumRepository,
        private UserRepository $userRepository,
        private GroupRepository $groupRepository,
        private AlbumPermissionManager $albumPermissionManager,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AlbumPermissions
    {
        $id = $uriVariables['albumId'] ?? null;
        $album = is_int($id) ? $this->albumRepository->find($id) : null;
        if (!$album instanceof Album) {
            throw new NotFoundHttpException('Album not found.');
        }

        if ($album->getStatus() !== Album::STATUS_PRIVATE) {
            throw AdminUserPolicy::invalid('albumId', 'Permissions only apply to private albums.');
        }

        $userIds = array_values(array_unique($data->userIds));
        $users = $this->userRepository->findBy(['id' => $userIds]);
        if (count($users) !== count($userIds)) {
            throw AdminUserPolicy::invalid('userIds', 'Some users do not exist.');
        }

        $groupIds = array_values(array_unique($data->groupIds));
        $groups = $this->groupRepository->findBy(['id' => $groupIds]);
        if (count($groups) !== count($groupIds)) {
            throw AdminUserPolicy::invalid('groupIds', 'Some groups do not exist.');
        }

        $this->albumPermissionManager->set($album, array_values($users), array_values($groups), $data->applyToSubAlbums);
        $this->entityManager->refresh($album);

        return AlbumPermissionsProvider::create($album);
    }
}
