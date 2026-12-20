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

use App\DataMapper\AlbumMapper;
use App\DataMapper\ImageMapper;
use App\DataMapper\UserMapper;
use App\Enum\AlbumImageDeletionMode;
use App\Repository\ImageAlbumRepository;

/**
 * Sub-albums are deleted with their parents.
 */
class AlbumRemover
{
    public function __construct(
        private readonly AlbumMapper $albumMapper,
        private readonly ImageMapper $imageMapper,
        private readonly UserMapper $userMapper,
        private readonly ImageAlbumRepository $imageAlbumRepository,
    ) {
    }

    /**
     * Returns the number of deleted images.
     *
     * @param list<int> $ids
     */
    public function delete(array $ids, AlbumImageDeletionMode $mode = AlbumImageDeletionMode::DELETE_ORPHANS): int
    {
        if ($ids === []) {
            return 0;
        }

        $albumIds = array_values(array_unique(array_map(intval(...), [...$ids, ...$this->albumMapper->getRepository()->getSubcatIds($ids)])));

        $imageIds = [];
        if ($mode !== AlbumImageDeletionMode::NO_DELETE) {
            $imageIds = $this->imageAlbumRepository->findImageIdsInAlbums($albumIds);
            if ($mode === AlbumImageDeletionMode::DELETE_ORPHANS) {
                $imageIds = array_values(array_diff($imageIds, $this->imageAlbumRepository->findImageIdsOutsideAlbums($imageIds, $albumIds)));
            }
        }

        // images physically stored in the album directory cannot outlive it
        foreach ($this->imageMapper->getRepository()->findBy(['storage_category_id' => $albumIds]) as $image) {
            $imageIds[] = (int) $image->getId();
        }

        $deleted = $this->imageMapper->deleteElements(array_values(array_unique($imageIds)), true);

        $this->albumMapper->deleteAlbums($albumIds);
        $this->albumMapper->updateGlobalRank();
        $this->userMapper->invalidateUserCache();

        return $deleted;
    }
}
