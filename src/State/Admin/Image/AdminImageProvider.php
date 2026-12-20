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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminImage;
use App\Entity\Image;
use App\Repository\ImageRepository;
use App\State\QueryFilters;
use ArrayIterator;
use Override;

/**
 * @implements ProviderInterface<AdminImage>
 */
final readonly class AdminImageProvider implements ProviderInterface
{
    public function __construct(
        private ImageRepository $imageRepository,
        private AdminImageFactory $adminImageFactory,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return AdminImage|TraversablePaginator<AdminImage>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminImage|TraversablePaginator|null
    {
        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $image = is_int($id) ? $this->imageRepository->find($id) : null;

            return $image instanceof Image ? $this->adminImageFactory->create($image) : null;
        }

        $filters = QueryFilters::fromContext($context);
        $albumId = $filters->getInt('album', 1);
        $md5sums = self::split($filters->getString('md5sum'));
        $files = self::split($filters->getString('file'));

        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator(array_map(
                $this->adminImageFactory->create(...),
                $this->imageRepository->findForAdmin($albumId, $md5sums, $files, $offset, $limit)
            )),
            $this->pagination->getPage($context),
            $limit,
            $this->imageRepository->countForAdmin($albumId, $md5sums, $files),
        );
    }

    /**
     * @return list<string>
     */
    private static function split(?string $value): array
    {
        return $value === null ? [] : array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== ''));
    }
}
