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

use App\ApiResource\Admin\AdminAlbum;
use App\Entity\Album;
use App\Repository\AlbumRepository;
use App\Repository\ImageAlbumRepository;

/**
 * Names of parent albums and image counters are loaded once per request.
 */
final class AdminAlbumFactory
{
    /** @var array<int, string>|null */
    private ?array $names = null;

    /** @var array<int, int|string>|null */
    private ?array $imageCounts = null;

    public function __construct(
        private readonly AlbumRepository $albumRepository,
        private readonly ImageAlbumRepository $imageAlbumRepository,
    ) {
    }

    /**
     * After albums have been changed.
     */
    public function reset(): void
    {
        $this->names = null;
        $this->imageCounts = null;
    }

    public function create(Album $album): AdminAlbum
    {
        if ($this->names === null) {
            $this->names = [];
            foreach ($this->albumRepository->findAll() as $each) {
                $this->names[(int) $each->getId()] = (string) $each->getName();
            }
        }

        $this->imageCounts ??= $this->imageAlbumRepository->countImagesByAlbum();

        $id = (int) $album->getId();
        $path = array_values(array_map(intval(...), array_filter(explode(',', (string) $album->getUppercats()), is_numeric(...))));
        if ($path === [] || end($path) !== $id) {
            $path[] = $id;
        }

        $names = $this->names;

        return new AdminAlbum(
            $id,
            (string) $album->getName(),
            $album->getComment(),
            $album->getParent()?->getId(),
            array_slice($path, 0, -1),
            implode(' / ', array_map(static fn (int $albumId): string => $names[$albumId] ?? '', $path)),
            (string) $album->getStatus(),
            (bool) $album->isVisible(),
            (bool) $album->isCommentable(),
            $album->getRank(),
            (int) ($this->imageCounts[$id] ?? 0),
            $album->getRepresentativePictureId(),
            $album->getLastModified(),
        );
    }
}
