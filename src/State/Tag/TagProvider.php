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

namespace App\State\Tag;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Tag;
use App\Repository\TagRepository;
use App\Security\VisibilityResolver;
use App\State\QueryFilters;
use ArrayIterator;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @implements ProviderInterface<Tag>
 */
final readonly class TagProvider implements ProviderInterface
{
    public function __construct(
        private VisibilityResolver $visibilityResolver,
        private TagRepository $tagRepository,
        private UrlGeneratorInterface $urlGenerator,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return Tag|TraversablePaginator<Tag>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Tag|TraversablePaginator|null
    {
        $criteria = $this->visibilityResolver->getImageCriteria($this->visibilityResolver->getUser());

        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $rows = is_int($id) ? $this->tagRepository->findVisibleWithImageCount($criteria, tag_id: $id) : [];

            return $this->createMany($rows)[0] ?? null;
        }

        $name = QueryFilters::fromContext($context)->getString('name');
        $page = $this->pagination->getPage($context);
        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator($this->createMany($this->tagRepository->findVisibleWithImageCount($criteria, null, $name, $offset, $limit))),
            $page,
            $limit,
            $this->tagRepository->countVisible($criteria, $name),
        );
    }

    /**
     * @param list<array{tag: \App\Entity\Tag, image_count: int}> $rows
     *
     * @return list<Tag>
     */
    private function createMany(array $rows): array
    {
        return array_map(fn (array $row): Tag => new Tag(
            $row['tag']->getId(),
            (string) $row['tag']->getName(),
            (string) $row['tag']->getUrlName(),
            $row['image_count'],
            $this->urlGenerator->generate('images_by_tags', ['tag_ids' => $row['tag']->toUrl()], UrlGeneratorInterface::ABSOLUTE_URL),
        ), $rows);
    }
}
