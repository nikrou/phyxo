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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminAlbum;
use App\DataMapper\AlbumMapper;
use App\Entity\Album;
use App\Repository\AlbumRepository;
use App\State\QueryFilters;
use ArrayIterator;
use Override;

/**
 * @implements ProviderInterface<AdminAlbum>
 */
final readonly class AdminAlbumProvider implements ProviderInterface
{
    public function __construct(
        private AlbumRepository $albumRepository,
        private AdminAlbumFactory $adminAlbumFactory,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return AdminAlbum|TraversablePaginator<AdminAlbum>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminAlbum|TraversablePaginator|null
    {
        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $album = is_int($id) ? $this->albumRepository->find($id) : null;

            return $album instanceof Album ? $this->adminAlbumFactory->create($album) : null;
        }

        $parentId = QueryFilters::fromContext($context)->getInt('parent');
        $criteria = match ($parentId) {
            null => [],
            0 => ['parent' => null],
            default => ['parent' => $parentId],
        };
        $albums = $this->albumRepository->findBy($criteria);
        usort($albums, AlbumMapper::globalRankCompare(...));

        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator(array_map($this->adminAlbumFactory->create(...), array_slice($albums, $offset, $limit))),
            $this->pagination->getPage($context),
            $limit,
            count($albums),
        );
    }
}
