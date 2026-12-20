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
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AlbumPermissions;
use App\Entity\Album;
use App\Entity\Group;
use App\Entity\User;
use App\Repository\AlbumRepository;
use Override;

/**
 * @implements ProviderInterface<AlbumPermissions>
 */
final readonly class AlbumPermissionsProvider implements ProviderInterface
{
    public function __construct(private AlbumRepository $albumRepository)
    {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?AlbumPermissions
    {
        $id = $uriVariables['albumId'] ?? null;
        $album = is_int($id) ? $this->albumRepository->find($id) : null;

        return $album instanceof Album ? self::create($album) : null;
    }

    public static function create(Album $album): AlbumPermissions
    {
        $userIds = array_map(static fn (User $user): int => (int) $user->getId(), $album->getUserAccess()->toArray());
        $groupIds = array_map(static fn (Group $group): int => (int) $group->getId(), $album->getGroupAccess()->toArray());
        $groupUserIds = [];
        foreach ($album->getGroupAccess() as $group) {
            foreach ($group->getUsers() as $user) {
                $groupUserIds[] = (int) $user->getId();
            }
        }

        $groupUserIds = array_values(array_unique($groupUserIds));
        sort($userIds);
        sort($groupIds);
        sort($groupUserIds);

        return new AlbumPermissions((int) $album->getId(), (string) $album->getStatus(), $userIds, $groupIds, $groupUserIds);
    }
}
