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

namespace App\State\Album;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Album;
use App\DataMapper\AlbumMapper;
use App\Entity\User;
use App\Entity\UserCacheAlbum;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\ImageRepository;
use App\Repository\UserCacheAlbumRepository;
use App\Security\VisibilityResolver;
use App\State\Image\ImageResourceFactory;
use App\State\QueryFilters;
use ArrayIterator;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Read from the album cache of the user (see UserProvider): it holds the counters of the visible images.
 *
 * @implements ProviderInterface<Album>
 */
final readonly class AlbumProvider implements ProviderInterface
{
    public function __construct(
        private VisibilityResolver $visibilityResolver,
        private UserCacheAlbumRepository $userCacheAlbumRepository,
        private ImageRepository $imageRepository,
        private ImageResourceFactory $imageResourceFactory,
        private UrlGeneratorInterface $urlGenerator,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return Album|TraversablePaginator<Album>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Album|TraversablePaginator|null
    {
        $user = $this->visibilityResolver->getUser();
        $forbiddenAlbums = $this->visibilityResolver->getForbiddenAlbums($user);
        $criteria = $this->visibilityResolver->getImageCriteria($user);

        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $userCacheAlbums = is_int($id) ? $this->userCacheAlbumRepository->findVisibleAlbums($this->getUserId($user), $forbiddenAlbums, album_id: $id) : [];

            return $this->createMany($userCacheAlbums, $criteria)[0] ?? null;
        }

        $parentId = QueryFilters::fromContext($context)->getInt('parent');
        $userCacheAlbums = $this->userCacheAlbumRepository->findVisibleAlbums($this->getUserId($user), $forbiddenAlbums, parent_id: $parentId);
        usort($userCacheAlbums, static fn (UserCacheAlbum $a, UserCacheAlbum $b): int => AlbumMapper::globalRankCompare($a->getAlbum(), $b->getAlbum()));

        $page = $this->pagination->getPage($context);
        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator($this->createMany(array_slice($userCacheAlbums, $offset, $limit), $criteria)),
            $page,
            $limit,
            count($userCacheAlbums),
        );
    }

    /**
     * @param list<UserCacheAlbum> $userCacheAlbums
     *
     * @return list<Album>
     */
    private function createMany(array $userCacheAlbums, VisibleImageCriteria $criteria): array
    {
        // representative images are only shown when the user can see them
        $representativeIds = [];
        foreach ($userCacheAlbums as $userCacheAlbum) {
            if (($representativeId = $this->getRepresentativeId($userCacheAlbum)) !== null) {
                $representativeIds[] = $representativeId;
            }
        }

        $representatives = $this->imageRepository->findVisibleByIds(array_values(array_unique($representativeIds)), $criteria);

        $albums = [];
        foreach ($userCacheAlbums as $userCacheAlbum) {
            $album = $userCacheAlbum->getAlbum();
            $id = (int) $album->getId();
            $representativeId = $this->getRepresentativeId($userCacheAlbum);
            $representative = $representativeId !== null ? ($representatives[$representativeId] ?? null) : null;

            $albums[] = new Album(
                $id,
                (string) $album->getName(),
                $album->getComment(),
                $album->getParent()?->getId(),
                (int) $userCacheAlbum->getNbImages(),
                (int) $userCacheAlbum->getCountImages(),
                (int) $userCacheAlbum->getNbAlbums(),
                (int) $userCacheAlbum->getCountAlbums(),
                $userCacheAlbum->getDateLast(),
                $userCacheAlbum->getMaxDateLast(),
                $representative !== null ? $representativeId : null,
                $representative !== null ? $this->imageResourceFactory->getThumbnailUrl($representative) : null,
                $this->urlGenerator->generate('album', ['album_id' => $id], UrlGeneratorInterface::ABSOLUTE_URL),
            );
        }

        return $albums;
    }

    private function getRepresentativeId(UserCacheAlbum $userCacheAlbum): ?int
    {
        return $userCacheAlbum->getUserRepresentativePicture() ?? $userCacheAlbum->getAlbum()->getRepresentativePictureId();
    }

    private function getUserId(User $user): int
    {
        return (int) $user->getId();
    }
}
