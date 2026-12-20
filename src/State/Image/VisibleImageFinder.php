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

namespace App\State\Image;

use App\Entity\Image;
use App\Entity\User;
use App\Repository\ImageRepository;
use App\Security\VisibilityResolver;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class VisibleImageFinder
{
    public function __construct(
        private VisibilityResolver $visibilityResolver,
        private ImageRepository $imageRepository,
    ) {
    }

    /**
     * @return array{0: Image, 1: User}
     *
     * @throws NotFoundHttpException
     */
    public function find(mixed $imageId): array
    {
        $user = $this->visibilityResolver->getUser();
        $image = is_int($imageId) || (is_string($imageId) && ctype_digit($imageId))
            ? $this->imageRepository->findOneVisible((int) $imageId, $this->visibilityResolver->getImageCriteria($user))
            : null;
        if (!$image instanceof Image) {
            throw new NotFoundHttpException('Image not found.');
        }

        return [$image, $user];
    }
}
