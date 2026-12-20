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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Image;
use App\Entity\Image as ImageEntity;
use App\Repository\AlbumRepository;
use App\Repository\ImageRepository;
use App\Security\VisibilityResolver;
use App\State\QueryFilters;
use ArrayIterator;
use Override;
use Phyxo\Conf;

/**
 * @implements ProviderInterface<Image>
 */
final readonly class ImageProvider implements ProviderInterface
{
    public function __construct(
        private VisibilityResolver $visibilityResolver,
        private ImageRepository $imageRepository,
        private AlbumRepository $albumRepository,
        private ImageResourceFactory $imageResourceFactory,
        private Pagination $pagination,
        private Conf $conf,
    ) {
    }

    /**
     * @return Image|TraversablePaginator<Image>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Image|TraversablePaginator|null
    {
        $user = $this->visibilityResolver->getUser();
        $forbiddenAlbums = $this->visibilityResolver->getForbiddenAlbums($user);
        $criteria = $this->visibilityResolver->getImageCriteria($user);

        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $image = is_int($id) ? $this->imageRepository->findOneVisible($id, $criteria) : null;

            return $image instanceof ImageEntity ? $this->imageResourceFactory->createMany([$image], $user, $forbiddenAlbums)[0] : null;
        }

        $filters = QueryFilters::fromContext($context);
        $albumIds = [];
        $albumId = $filters->getInt('album', 1);
        $recursive = $filters->getBool('recursive');
        if ($albumId !== null) {
            $albumIds = $recursive
                ? array_values(array_unique([$albumId, ...array_map(intval(...), $this->albumRepository->getSubcatIds([$albumId]))]))
                : [$albumId];
        }

        $criteria = $criteria->with(
            $albumIds,
            $filters->getIntList('tags'),
            $filters->getString('tagMode', ['and', 'or']) !== 'or',
            $filters->getString('q'),
        );

        $page = $this->pagination->getPage($context);
        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);
        $images = $this->imageRepository->findVisible($criteria, $this->getOrder($filters), $offset, $limit);

        return new TraversablePaginator(
            new ArrayIterator($this->imageResourceFactory->createMany($images, $user, $forbiddenAlbums)),
            $page,
            $limit,
            $this->imageRepository->countVisible($criteria),
        );
    }

    /**
     * Always ends with the id, so that pages are stable.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function getOrder(QueryFilters $filters): array
    {
        $order = $filters->getOrder(Image::ORDER_FIELDS);

        if ($order === []) {
            $defaultOrder = $this->conf['order_by'];
            foreach (is_array($defaultOrder) ? $defaultOrder : [] as $sort) {
                if (is_array($sort) && in_array($sort[0] ?? null, Image::ORDER_FIELDS, true) && is_string($sort[1] ?? null) && in_array(strtoupper($sort[1]), ['ASC', 'DESC'], true)) {
                    $order[] = [(string) $sort[0], strtoupper($sort[1])];
                }
            }
        }

        if (!in_array('id', array_column($order, 0), true)) {
            $order[] = ['id', 'ASC'];
        }

        return $order;
    }
}
