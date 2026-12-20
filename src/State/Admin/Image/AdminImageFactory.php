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

namespace App\State\Admin\Image;

use App\ApiResource\Admin\AdminImage;
use App\Entity\Image;
use App\Entity\ImageAlbum;
use App\Entity\ImageTag;
use App\State\Image\ImageResourceFactory;

final readonly class AdminImageFactory
{
    public function __construct(private ImageResourceFactory $imageResourceFactory)
    {
    }

    public function create(Image $image): AdminImage
    {
        $albumIds = [];
        foreach ($image->getImageAlbums() as $imageAlbum) {
            if ($imageAlbum instanceof ImageAlbum) {
                $albumIds[] = (int) $imageAlbum->getAlbum()?->getId();
            }
        }

        $tagIds = [];
        foreach ($image->getImageTags() as $imageTag) {
            if ($imageTag instanceof ImageTag && $imageTag->isValidated()) {
                $tagIds[] = (int) $imageTag->getTag()?->getId();
            }
        }

        sort($albumIds);
        sort($tagIds);

        return new AdminImage(
            (int) $image->getId(),
            (string) $image->getName(),
            $image->getComment(),
            $image->getAuthor(),
            (string) $image->getFile(),
            $image->getMd5sum(),
            $image->getLevel()->value,
            $image->getWidth(),
            $image->getHeight(),
            $image->getFilesize(),
            (int) $image->getHit(),
            $image->getRatingScore(),
            $image->getDateCreation(),
            $image->getDateAvailable(),
            array_values(array_unique($albumIds)),
            array_values(array_unique($tagIds)),
            $this->imageResourceFactory->getThumbnailUrl($image),
        );
    }
}
