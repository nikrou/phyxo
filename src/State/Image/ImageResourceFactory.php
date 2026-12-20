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

use App\ApiResource\Image;
use App\Entity\Image as ImageEntity;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\ImageSizeType;
use App\Enum\PictureSectionType;
use App\Repository\ImageAlbumRepository;
use App\Repository\TagRepository;
use Phyxo\Image\DerivativeImage;
use Phyxo\Image\ImageStandardParams;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The images given must already be known to be visible to the user.
 */
final readonly class ImageResourceFactory
{
    public function __construct(
        private ImageStandardParams $imageStandardParams,
        private UrlGeneratorInterface $urlGenerator,
        private ImageAlbumRepository $imageAlbumRepository,
        private TagRepository $tagRepository,
    ) {
    }

    /**
     * @param list<ImageEntity> $images
     * @param list<int>         $forbiddenAlbums
     *
     * @return list<Image>
     */
    public function createMany(array $images, User $user, array $forbiddenAlbums): array
    {
        $imageIds = array_map(static fn (ImageEntity $image): int => (int) $image->getId(), $images);
        $albumIdsByImage = $this->imageAlbumRepository->findAllowedAlbumIdsByImages($imageIds, $forbiddenAlbums);
        $tagsByImage = $this->tagRepository->findValidatedByImages($imageIds);

        $resources = [];
        foreach ($images as $image) {
            $id = (int) $image->getId();
            $albumIds = $albumIdsByImage[$id] ?? [];

            $resources[] = new Image(
                $id,
                (string) $image->getName(),
                $image->getComment(),
                $image->getAuthor() === '' ? null : $image->getAuthor(),
                $image->getFile(),
                $image->getWidth() ?: null,
                $image->getHeight() ?: null,
                $image->getFilesize(),
                (int) $image->getHit(),
                $image->getRatingScore(),
                $image->getDateCreation(),
                $image->getDateAvailable(),
                $image->getLatitude(),
                $image->getLongitude(),
                $albumIds,
                array_map(static fn (Tag $tag): array => ['id' => $tag->getId(), 'name' => (string) $tag->getName()], $tagsByImage[$id] ?? []),
                $albumIds === [] ? null : $this->urlGenerator->generate(
                    'picture',
                    ['image_id' => $id, 'section' => PictureSectionType::ALBUM->value, 'element_id' => $albumIds[0]],
                    UrlGeneratorInterface::ABSOLUTE_URL
                ),
                $user->getUserInfos()->hasEnabledHigh() ? $this->urlGenerator->generate('download_picture', ['image_id' => $id], UrlGeneratorInterface::ABSOLUTE_URL) : null,
                $this->getDerivatives($image),
            );
        }

        return $resources;
    }

    public function getThumbnailUrl(ImageEntity $image): ?string
    {
        $derivative = $this->imageStandardParams->getOne(ImageSizeType::THUMB->value, $image);

        return $derivative instanceof DerivativeImage ? $this->getDerivativeUrl($derivative) : null;
    }

    /**
     * @return array<string, array{url: string, width: ?int, height: ?int}>
     */
    private function getDerivatives(ImageEntity $image): array
    {
        $derivatives = [];
        foreach ($this->imageStandardParams->getAll($image) as $type => $derivative) {
            $size = $derivative->getSize();
            $derivatives[$type] = [
                'url' => $this->getDerivativeUrl($derivative),
                'width' => $size[0] ?? null,
                'height' => $size[1] ?? null,
            ];
        }

        return $derivatives;
    }

    private function getDerivativeUrl(DerivativeImage $derivative): string
    {
        return match ($derivative->getType()) {
            ImageSizeType::CUSTOM => $this->urlGenerator->generate(
                'media_custom',
                ['path' => $derivative->getPathBasename(), 'sizes' => $derivative->getUrlSize(), 'image_extension' => $derivative->getExtension()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
            ImageSizeType::ORIGINAL => $this->urlGenerator->generate(
                'media_original',
                ['path' => $derivative->getPathBasename(), 'image_extension' => $derivative->getExtension()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
            default => $this->urlGenerator->generate(
                'media',
                ['path' => $derivative->getPathBasename(), 'derivative' => $derivative->getUrlType(), 'image_extension' => $derivative->getExtension()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
        };
    }
}
