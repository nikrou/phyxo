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

namespace App\State\Admin\Tag;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminTag;
use App\Entity\Tag;
use App\Repository\ImageTagRepository;
use App\Repository\TagRepository;
use App\State\QueryFilters;
use ArrayIterator;
use Override;

/**
 * @implements ProviderInterface<AdminTag>
 */
final readonly class AdminTagProvider implements ProviderInterface
{
    public function __construct(
        private TagRepository $tagRepository,
        private ImageTagRepository $imageTagRepository,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return AdminTag|TraversablePaginator<AdminTag>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminTag|TraversablePaginator|null
    {
        $counts = $this->imageTagRepository->countValidatedImagesByTag();

        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $tag = is_int($id) ? $this->tagRepository->find($id) : null;

            return $tag instanceof Tag ? self::create($tag, $counts) : null;
        }

        $name = QueryFilters::fromContext($context)->getString('name');
        $tags = array_values(array_filter(
            $this->tagRepository->findBy([], ['name' => 'ASC', 'id' => 'ASC']),
            static fn (Tag $tag): bool => $name === null || mb_stripos((string) $tag->getName(), $name) !== false,
        ));

        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator(array_map(static fn (Tag $tag): AdminTag => self::create($tag, $counts), array_slice($tags, $offset, $limit))),
            $this->pagination->getPage($context),
            $limit,
            count($tags),
        );
    }

    /**
     * @param array<int, int> $counts
     */
    public static function create(Tag $tag, array $counts): AdminTag
    {
        return new AdminTag($tag->getId(), (string) $tag->getName(), (string) $tag->getUrlName(), $counts[$tag->getId()] ?? 0, $tag->getLastModified());
    }
}
