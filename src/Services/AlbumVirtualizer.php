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

use App\Repository\AlbumRepository;
use App\Repository\ImageRepository;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Turns the albums synchronized from directories into virtual albums: the photos are copied to the upload directory,
 * the original files are left in place.
 */
class AlbumVirtualizer
{
    private readonly Filesystem $fs;

    public function __construct(
        private readonly ImageRepository $imageRepository,
        private readonly AlbumRepository $albumRepository,
        private readonly string $uploadDir,
        private readonly string $rootProjectDir,
    ) {
        $this->fs = new Filesystem();
    }

    public function virtualizeAll(): void
    {
        foreach ($this->imageRepository->findImagesInPhysicalAlbums() as $image) {
            $currentPath = $this->rootProjectDir . '/' . $image->getPath();
            if (!file_exists($currentPath)) {
                continue;
            }

            $image->setMd5sum((string) md5_file($currentPath));
            $dateAvailable = $image->getDateAvailable();
            $directory = sprintf('%s/%s', $this->uploadDir, $dateAvailable->format('Y/m/d'));
            $this->fs->mkdir($directory);
            $newPath = sprintf(
                '%s/%s-%s.%s',
                $directory,
                $dateAvailable->format('YmdHis'),
                substr((string) $image->getMd5sum(), 0, 8),
                pathinfo($currentPath, PATHINFO_EXTENSION)
            );

            $image->setStorageCategoryId(null);
            $image->setPath(sprintf('./%s%s', $this->fs->makePathRelative(dirname($newPath), $this->rootProjectDir), basename($newPath)));
            $this->imageRepository->addOrUpdateImage($image);
            $this->fs->copy($currentPath, $newPath);
        }

        $this->albumRepository->removePhysicalAlbums();
    }
}
