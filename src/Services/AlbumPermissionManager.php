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

namespace App\Services;

use App\DataMapper\UserMapper;
use App\Entity\Album;
use App\Entity\Group;
use App\Entity\User;
use App\Repository\AlbumRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A user or group allowed on an album is also allowed on its private parents, so that the album can be reached;
 * a user or group no longer allowed on an album is no longer allowed on its sub-albums either.
 */
class AlbumPermissionManager
{
    public function __construct(
        private readonly AlbumRepository $albumRepository,
        private readonly UserMapper $userMapper,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param list<User>  $users
     * @param list<Group> $groups
     */
    public function set(Album $album, array $users, array $groups, bool $applyToSubAlbums = false): void
    {
        $this->revoke(
            $album,
            array_values(array_filter($album->getUserAccess()->toArray(), static fn (User $user): bool => !in_array($user, $users, true))),
            array_values(array_filter($album->getGroupAccess()->toArray(), static fn (Group $group): bool => !in_array($group, $groups, true))),
            flush: false,
        );
        $this->grant($album, $users, $groups, $applyToSubAlbums);
    }

    /**
     * @param list<User>  $users
     * @param list<Group> $groups
     */
    public function grant(Album $album, array $users, array $groups, bool $applyToSubAlbums = false): void
    {
        $albums = $this->getPrivateParents($album);
        if ($applyToSubAlbums) {
            $albums = array_merge($albums, $this->getPrivateSubAlbums($album));
        }

        foreach ($albums as $target) {
            foreach ($users as $user) {
                $target->addUserAccess($user);
            }

            foreach ($groups as $group) {
                $target->addGroupAccess($group);
            }
        }

        $this->save();
    }

    /**
     * @param list<User>  $users
     * @param list<Group> $groups
     */
    public function revoke(Album $album, array $users, array $groups, bool $flush = true): void
    {
        foreach ($this->getPrivateSubAlbums($album) as $target) {
            foreach ($users as $user) {
                $target->removeUserAccess($user);
            }

            foreach ($groups as $group) {
                $target->removeGroupAccess($group);
            }
        }

        if ($flush) {
            $this->save();
        }
    }

    private function save(): void
    {
        $this->entityManager->flush();
        $this->userMapper->invalidateUserCache();
    }

    /**
     * The album included.
     *
     * @return list<Album>
     */
    private function getPrivateParents(Album $album): array
    {
        $ids = array_map(intval(...), explode(',', (string) $album->getUppercats()));
        $ids[] = $album->getId();

        return array_values(array_filter(
            $this->albumRepository->findBy(['id' => array_unique($ids)]),
            static fn (Album $parent): bool => $parent->getStatus() === Album::STATUS_PRIVATE,
        ));
    }

    /**
     * The album included.
     *
     * @return list<Album>
     */
    private function getPrivateSubAlbums(Album $album): array
    {
        $albums = [$album];
        foreach ($this->albumRepository->getSubAlbums([(int) $album->getId()]) as $subAlbum) {
            if ($subAlbum instanceof Album && $subAlbum->getId() !== $album->getId() && $subAlbum->getStatus() === Album::STATUS_PRIVATE) {
                $albums[] = $subAlbum;
            }
        }

        return $albums;
    }
}
